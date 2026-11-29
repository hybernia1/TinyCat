import "./runtime/dom.js";
import "./runtime/lifecycle.js";
import "./form-requests.js";
(function () {
  "use strict";
  var T = window.TinyCat, qsa = T.dom.all, encoder, selector = "[data-min-bytes],[data-max-bytes],[data-max-length],[data-min-length]";
  T.forms.setValidity = function (field, source, message) {
    var errors = field.__tinycatValidity ||= {};
    errors[source] = message;
    field.setCustomValidity(Object.values(errors).find(Boolean) || "");
  };
  function sync(scope) {
    (scope && scope.matches && scope.matches(selector) ? [scope] : qsa(selector, scope)).forEach(function (field) {
      var data = field.dataset, value = field.value || "", length = Array.from(value).length;
      var bytes = "minBytes" in data || "maxBytes" in data ? (encoder || (encoder = new TextEncoder())).encode(value).length : 0;
      var invalid = length > data.maxLength || length < data.minLength
        || value !== "" && bytes < data.minBytes || bytes > data.maxBytes;
      T.forms.setValidity(field, "constraints", invalid ? T.i18n.t("common.validation_invalid", { field: field.name }) : "");
    });
  }
  function init() {
    ["input", "change", "tinycat:editor-sync", "reset"].forEach(function (name) {
      document.addEventListener(name, function (event) {
        var field = event.target, form = field.form || (field.closest && field.closest("form"));
        if (name === "reset") { Promise.resolve().then(function () { sync(field); }); }
        else if (form) { sync((field.dataset.validationFor && form.elements.namedItem(field.dataset.validationFor)) || field); }
      });
    });
    document.addEventListener("click", function (event) {
      var submit = event.target.closest && event.target.closest('button,input[type="submit"]');
      if (submit && submit.type === "submit" && submit.form) { sync(submit.form); }
    }, true);
  }
  T.forms.syncConstraints = sync;
  T.lifecycle.register("form-constraints", { init: init, hydrate: sync, hydrateOrder: 11 });
}());
