import "./runtime/dom.js";
import "./runtime/api-client.js";
import "./runtime/urls.js";
(function () {
  "use strict";
  var T = window.TinyCat;
  var bindings = new WeakMap(), guards = new WeakMap(), submits = new WeakMap(), requests = new WeakMap(), locks = new WeakMap(), busyLocks = new WeakMap(), loading = new WeakMap();

  function controls(element) {
    return Array.from(element.elements || T.dom.all("button,input,select,textarea", element)).filter(function (field) { return "disabled" in field; });
  }

  function hold(map, element, start) {
    var state = map.get(element);
    if (!state) { state = { count: 0, restore: start() }; map.set(element, state); }
    state.count++;
    return function () { if (--state.count === 0) { state.restore(); map.delete(element); } };
  }
  // Each operation owns an idempotent release; only the final owner restores the snapshot.
  function lock(element, fields, busy) {
    var releases = fields.map(function (field) { return hold(locks, field, function () {
      var disabled = field.disabled; field.disabled = true;
      return function () { field.disabled = disabled; };
    }); });
    if (busy) releases.push(hold(busyLocks, element, function () {
      var previous = element.getAttribute("aria-busy"), wasLoading = element.classList.contains("is-loading");
      element.classList.add("is-loading"); element.setAttribute("aria-busy", "true");
      return function () {
        element.classList.toggle("is-loading", wasLoading);
        if (previous === null) { element.removeAttribute("aria-busy"); } else { element.setAttribute("aria-busy", previous); }
      };
    }));
    return function () { releases.splice(0).forEach(function (release) { release(); }); };
  }
  function setLoading(element, active) {
    if (!element) { return; }
    var release = loading.get(element);
    if (active && !release) { loading.set(element, lock(element, controls(element), true)); }
    else if (!active && release) { release(); loading.delete(element); }
  }

  var forms = T.forms = {
    loading: setLoading,
    lock: lock,
    controls: controls,
    data: function (form, submitter) { return new FormData(form, submitter || undefined); },
    validate: function (form) {
      if (forms.syncConstraints) { forms.syncConstraints(form); }
      return form.reportValidity();
    },
    setSubmitGuard: function (form, guard) { guards.set(form, guard); },
    canSubmit: function (form) { var guard = guards.get(form); return !guard || guard(); },
    request: function (form, url, options) {
      var entry = requests.get(form);
      if (entry) { return entry.promise; }
      var controller = new AbortController();
      var signal = options && options.signal;
      function abort() { controller.abort(); }
      if (signal) {
        if (signal.aborted) abort();
        else signal.addEventListener("abort", abort);
      }
      var release = lock(form, controls(form), true);
      entry = { controller: controller };
      entry.finish = function () {
        if (requests.get(form) !== entry) { return; }
        if (signal) { signal.removeEventListener("abort", abort); }
        release();
        requests.delete(form);
      };
      entry.promise = T.api.request(url, Object.assign({}, options, { signal: controller.signal })).finally(entry.finish);
      requests.set(form, entry);
      return entry.promise;
    },
    cancel: function (form) { if (submits.delete(form)) { delete form.dataset.apiBusy; } var entry = requests.get(form); if (entry) { entry.controller.abort(); entry.finish(); } },
    dispose: function (form) { guards.delete(form); if (bindings.has(form)) { bindings.get(form)(); } else { forms.cancel(form); } },
    submit: async function (form, submitter, settings) {
      settings = settings || {};
      if (submits.has(form) || !forms.validate(form)) { return; }
      var token = {}; submits.set(form, token);
      form.dataset.apiBusy = "true";
      function current() { return submits.get(form) === token && form.isConnected !== false && (!settings.current || settings.current()); }
      try {
        if (!await forms.canSubmit(form) || !current()) { return; }
        var body = forms.data(form, submitter);
        var method = String(settings.method || body.get("_method") || form.method || "POST").toUpperCase();
        body.delete("_method");
        var submission = { method: method, body: body, url: settings.url || form.action || window.location.href };
        if (method === "GET") { submission.url = T.urls.formUrl(submission.url, body, [], settings.keepEmpty !== false); }
        if (settings.prepare && await settings.prepare(submission) === false || !current()) { return; }
        var result = await forms.request(form, submission.url, { method: method, body: method === "GET" || method === "HEAD" ? undefined : body, signal: submission.signal });
        if (current() && settings.apply) { await settings.apply(result.data, result); }
      } catch (error) {
        if (current() && error.name !== "AbortError") {
          var fields = T.api.errors(error);
          if (settings.error) { settings.error(error, fields); }
          else { form.dispatchEvent(new CustomEvent("tinycat:api-error", { bubbles: true, detail: { error: error, fields: fields } })); }
        }
      } finally {
        if (submits.get(form) === token) { submits.delete(form); delete form.dataset.apiBusy; }
        if (settings.finish) { settings.finish(); }
      }
    },
    bind: function (form, options) {
      if (bindings.has(form)) { bindings.get(form)(); }
      var disposed = false;
      var listener = function (event) {
        event.preventDefault();
        return forms.submit(form, event.submitter, Object.assign({}, options, { current: function () { return !disposed; } }));
      };
      form.addEventListener("submit", listener);
      var dispose = function () {
        disposed = true;
        forms.cancel(form);
        form.removeEventListener("submit", listener);
        bindings.delete(form);
      };
      bindings.set(form, dispose);
      return dispose;
    }
  };
}());
