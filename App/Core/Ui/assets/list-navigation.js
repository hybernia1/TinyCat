import "./runtime/navigation.js";
import "./runtime/dom.js";
import "./runtime/request-lifecycle.js";
import "./runtime/lifecycle.js";
(function () {
  "use strict";
  var T = window.TinyCat, definitions = new Map();
  function definition(target) {
    return target && Array.from(definitions.values()).find(function (item) { return document.querySelector(item.target) === target; });
  }
  function historyUrl(source, fallback, formData) {
    var setting = source && source.dataset ? source.dataset.history : "";

    if (!setting || setting === "false") {
      return "";
    }

    if (formData) {
      return T.urls.formUrl(setting === "true" ? fallback : setting, formData, ["api", "view", "_csrf"]);
    }

    return setting === "true" ? fallback : setting;
  }
  function currentAjaxUrl(trigger) {
    var current = new URL(window.location.href);
    var source = new URL(trigger.dataset.url || trigger.getAttribute("href") || window.location.href, window.location.href);

    source.searchParams.forEach(function (value, key) {
      current.searchParams.set(key, value);
    });

    return T.navigation.compact(current);
  }
  T.lists = {
    historyUrl: historyUrl, currentAjaxUrl: currentAjaxUrl,
    preserve: function (source) {
      var filter = T.filters && T.filters.capture(source), menu = T.popovers && T.popovers.capture(source);
      return function () {
        if (filter) { T.filters.restore(filter); }
        if (menu) { T.popovers.restore(menu); }
      };
    },

    load: async function (target, route, options) {
      options = options || {};
      var url = route.url(), page = window.location.pathname + window.location.search;
      var request = T.requests.begin(target);
      function current() { return request.current() && route.url() === url && page === window.location.pathname + window.location.search && (!options.current || options.current()); }
      try {
        var data = await T.api.request(url, { method: "GET", cache: "no-store", signal: request.signal });
        if (!current() || (options.changed && !options.changed(data))) { return false; }
        var restore = T.lists.preserve(target.contains(document.activeElement) ? document.activeElement : target);
        route.apply(target, data); T.lifecycle.hydrate(target); restore();
        return true;
      } catch (error) {
        if (!options.silent && error.name !== "AbortError" && current()) { T.dom.emit(document, "tinycat:navigation-error", { error: error }); }
        return false;
      } finally { request.finish(); }
    },

    register: function (path, item) {
      if (definitions.has(item.target)) { throw new TypeError("Duplicate list: " + item.target); }
      T.navigation.register(path, { target: item.target, load: function (target) { return T.lists.load(target, item); } });
      definitions.set(item.target, item);
    },
    isRead: function (source) {
      return String(source.dataset.apiMethod || source.dataset.method || source.getAttribute("method") || (source.getAttribute("href") ? "GET" : "POST")).toUpperCase() === "GET";
    },
    result: function (selector, source, response, target) {
      var item = definitions.get(selector);
      if (!item || !item.api) { return false; }
      var url = new URL(source.dataset.ajaxAction || source.getAttribute("action") || source.getAttribute("href") || "/", window.location.href);
      if (url.origin !== window.location.origin || !(url.pathname === item.api || url.pathname.startsWith(item.api + "/"))) { return false; }
      if (target && document.querySelector(selector) === target) {
        if (T.lists.isRead(source)) { item.apply(target, response); return [target]; }
        T.lists.refresh(target);
      }
      return [];
    },
    url: function (url, target) {
      if (!url || !target) { return url; }
      var item = definition(target);
      if (!item) { return url; }
      var next = new URL(url, window.location.href), current = new URL(window.location.href);
      (item.keepQuery || []).forEach(function (key) {
        if (!next.searchParams.has(key) && current.searchParams.has(key)) { next.searchParams.set(key, current.searchParams.get(key)); }
      });
      return T.navigation.compact(next);
    },
    refresh: async function (target) {
      var item = definition(target);
      if (!item || target.isConnected === false) { return false; }
      return T.lists.load(target, item);
    }
  };
}());
