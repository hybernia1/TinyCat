import "./lifecycle.js";
(function () {
  "use strict";
  var T = window.TinyCat, pending = new Map();
  function cancel(owner) {
    var request = pending.get(owner);
    if (!request) { return; }
    pending.delete(owner);
    if (request.controller) { request.controller.abort(); }
  }
  function advance(owner) {
    var state = owner.dataset || {}, generation = Number(state.apiGeneration || 0) + 1;
    state.apiGeneration = String(generation);
    return function () { return Number(state.apiGeneration) === generation; };
  }
  T.requests = {
    cancel: cancel,
    isPending: function (owner) { return pending.has(owner); },
    invalidate: function (owner) {
      cancel(owner);
      return advance(owner);
    },
    cancelAll: function (prefix) { pending.forEach(function (_request, owner) { if (typeof owner === "string" && owner.startsWith(prefix)) cancel(owner); }); },
    begin: function (owner, abortable) {
      var currentGeneration = T.requests.invalidate(owner);
      var controller = abortable === false ? null : new AbortController();
      var request = {
        controller: controller,
        signal: controller ? controller.signal : undefined,
        current: function () { return pending.get(owner) === request && owner.isConnected !== false && currentGeneration(); },
        finish: function () { if (pending.get(owner) === request) { pending.delete(owner); } }
      };
      pending.set(owner, request);
      return request;
    }
  };
  T.lifecycle.register("requests", { dispose: function (root) {
    pending.forEach(function (_request, owner) { if (typeof owner !== "string" && (root === owner || (root.contains && root.contains(owner)))) { cancel(owner); } });
  } });
}());
