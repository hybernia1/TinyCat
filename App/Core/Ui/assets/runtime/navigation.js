import "./urls.js";
import "./request-lifecycle.js";
import "./dom.js";
import "./api-client.js";
import "./lifecycle.js";
(function () {
  "use strict";
  var T = window.TinyCat, routes = new Map(), helpUrl = null, pageRoute = null, overlay = null, beforeLeave = function () { return true; };
  var initial = new URL(window.location.href), renderedPage = initial.pathname + initial.search;
  T.navigation = {
    compact: T.urls.compact,
    push: function (url) { if (url && window.history && window.history.pushState) { window.history.pushState({}, "", url); var page = new URL(url, window.location.href); renderedPage = page.pathname + page.search; } },
    guard: function (check) { beforeLeave = check; },
    help: function (url) { helpUrl = url; },
    go: async function (url) {
      if (!(await beforeLeave())) return;
      var replace = overlay && overlay.leave();
      if (pageRoute && pageRoute.accepts(new URL(url, window.location.href))) {
        await pageRoute.visit(new URL(url, window.location.href), null, replace);
        return;
      }
      window.location[replace ? "replace" : "assign"](url);
    },
    registerOverlay: function (provider) { if (overlay) throw new TypeError("Duplicate navigation overlay provider."); overlay = provider; },
    canLeave: function () { return beforeLeave(); },
    registerPage: function (route) { if (pageRoute) { throw new TypeError("Duplicate page navigation provider."); } pageRoute = T.navigation.createPageRoute(route); },
    register: function (path, route) { if (routes.has(path)) { throw new TypeError("Duplicate history route: " + path); } routes.set(path, route); },
    pageUrl: function (url) { if (url) renderedPage = url.pathname + url.search; return renderedPage; },
    restorePage: async function (event, url) {
      var page = new URL(url || window.location.href, window.location.href);
      if (pageRoute && pageRoute.accepts(page)) {
        return pageRoute.restore(event, page);
      }
      var route = routes.get(page.pathname), target = route && document.querySelector(route.target);
      if (!target) { return false; }
      var restored = await route.load(target);
      if (restored) { renderedPage = page.pathname + page.search; }
      return restored;
    },
    restore: async function (event) {
      var handled = overlay && overlay.restore(event);
      var result = handled && await handled ? undefined : await T.navigation.restorePage(event);
      if (pageRoute && pageRoute.afterRestore) { pageRoute.afterRestore(); }
      return result;
    }
  };
  T.lifecycle.register("navigation", { init: function () {
    window.addEventListener("popstate", T.navigation.restore);
    document.addEventListener("keydown", function (event) {
      if (!helpUrl || event.key !== "F1" || event.defaultPrevented || event.ctrlKey || event.metaKey || event.altKey || event.shiftKey) { return; }
      event.preventDefault(); if (window.location.pathname !== helpUrl) { T.navigation.go(helpUrl); }
    }, true);
  } });
}());
