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
  T.requests = {
    cancel: cancel,
    cancelAll: function (prefix) { pending.forEach(function (_request, owner) { if (typeof owner === "string" && owner.startsWith(prefix)) cancel(owner); }); },
    begin: function (owner, abortable) {
      cancel(owner);
      var state = owner.dataset || {}, generation = Number(state.apiGeneration || 0) + 1;
      state.apiGeneration = String(generation);
      var controller = abortable === false ? null : new AbortController();
      var request = {
        controller: controller,
        signal: controller ? controller.signal : undefined,
        current: function () { return pending.get(owner) === request && owner.isConnected !== false && Number(state.apiGeneration) === generation; },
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
