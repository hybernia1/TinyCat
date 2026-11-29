import "../../Ui/assets/runtime/dom-scope.js";
import "../../Ui/assets/descriptions.js";
import "../../Ui/assets/runtime/deferred-request.js";
import "../../Ui/assets/runtime/api-client.js";
import "../../Ui/assets/runtime/lifecycle.js";
import "../../Ui/assets/component-builders.js";
import "../../Ui/assets/form-state.js";
import "../../Ui/assets/form-constraints.js";
(function () {
  var T = window.TinyCat, states = new WeakMap(), sequence = 0;
  function fields(root) { return T.dom.includingRoot("input[data-email-check-url]", root); }
  function value(input) { return input.value.trim().toLowerCase(); }
  function bind(input) {
    if (states.has(input)) { return; }
    var form = input.form;
    var status = document.createElement("span");
    status.id = "email-check-" + (++sequence); status.className = "help"; status.setAttribute("role", "status"); status.setAttribute("aria-live", "polite");
    input.closest(".field").appendChild(status);
    T.dom.describedBy(input, status.id, true);
    function reset() {
      T.requests.cancel(input); T.forms.setValidity(input, "email", ""); T.forms.clearErrors(form, input.name);
      status.textContent = "";
    }
    function invalid(message) {
      status.textContent = "";
      T.forms.setValidity(input, "email", message);
      var errors = {}; errors[input.name] = [input.validationMessage];
      T.forms.applyErrors(form, errors, false);
    }
    function update() {
      reset(); T.forms.syncConstraints(input);
      var email = value(input);
      if (!email || !input.validity.valid) { return; }
      T.requests.defer(input, 450, async function (request) {
        function current() { return request.current() && email === value(input); }
        status.textContent = T.ui.text("account.email_checking");
        try {
          var response = await T.api.request(input.dataset.emailCheckUrl, { method: "POST", body: { email: email }, signal: request.signal });
          if (!current()) { return; }
          var taken = response.data.available === false;
          var message = T.ui.text(taken ? "account.messages.email_taken" : "account.email_available");
          if (taken) { invalid(message); } else { status.textContent = message; }
        } catch (error) {
          if (current() && error.name !== "AbortError") {
            var errors = T.api.errors(error), message = errors.email && errors.email[0];
            if (message) { invalid(message); } else { status.textContent = T.ui.text("account.email_check_failed"); }
          }
        } finally { request.finish(); }
      });
    }
    form.addEventListener("reset", reset);
    input.addEventListener("input", update); input.addEventListener("change", update);
    states.set(input, function () {
      T.requests.cancel(input); form.removeEventListener("reset", reset); input.removeEventListener("input", update); input.removeEventListener("change", update);
      T.forms.setValidity(input, "email", ""); T.forms.clearErrors(form, input.name);
      T.dom.describedBy(input, status.id, false);
      status.remove(); states.delete(input);
    });
  }
  T.lifecycle.register("email-availability", {
    hydrate: function (root) { fields(root).forEach(bind); },
    dispose: function (root) { fields(root).forEach(function (input) { var dispose = states.get(input); if (dispose) { dispose(); } }); }
  });
}());
