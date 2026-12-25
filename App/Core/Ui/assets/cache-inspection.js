import "./runtime/request-lifecycle.js";
import "./runtime/i18n.js";
(function () {
  "use strict";
  var T = window.TinyCat, complete = new WeakSet();
  function inspect(row) {
    if (complete.has(row) || T.requests.isPending(row)) return;
    var url = new URL(row.dataset.cacheProbeUrl, window.location.href);
    if (url.origin !== window.location.origin) return;
    var request = T.requests.begin(row);
    fetch(url.href, { signal: request.signal, credentials: "omit", redirect: "error", cache: "no-cache" }).then(async function (response) {
      if (!response.ok) throw new Error("HTTP " + response.status);
      await response.arrayBuffer();
      if (!request.current()) return;
      row.querySelectorAll("[data-cache-header]").forEach(function (node) {
        var encoding = node.dataset.cacheHeader === "content-encoding", value = response.headers.get(node.dataset.cacheHeader);
        if (encoding) {
          var compressed = Boolean(value && value.toLowerCase() !== "identity");
          node.classList.remove("badge-info", "badge-success", "badge-danger"); node.classList.add(compressed ? "badge-success" : "badge-info");
          node.textContent = compressed ? value : T.i18n.t("admin.cache.no_encoding");
        } else { node.textContent = value || "\u2014"; }
      });
      complete.add(row);
    }).catch(function (error) {
      if (error.name === "AbortError" || !request.current()) return;
      row.querySelectorAll("[data-cache-header]").forEach(function (node) {
        node.textContent = T.i18n.t("admin.cache.observe_error");
        if (node.dataset.cacheHeader === "content-encoding") { node.classList.remove("badge-info", "badge-success"); node.classList.add("badge-danger"); }
      });
    }).finally(request.finish);
  }
  T.lifecycle.register("cache-inspection", {
    hydrate: function (root) {
      if (root.matches && root.matches("[data-cache-probe-url]")) inspect(root);
      root.querySelectorAll("[data-cache-probe-url]").forEach(inspect);
    }
  });
}());
