import "../../Ui/assets/runtime/component-renderer.js";
import "../../Ui/assets/runtime/lifecycle.js";
(function () {
  "use strict";
  var T = window.TinyCat;
  T.captcha = {
    refresh: function (form, config) {
      var old = form.querySelector("[data-captcha]");
      if (old) { old.remove(); }
      if (!config || !config.enabled) { return; }
      form.appendChild(T.components.render("ui/captcha", { config: config }));
      T.lifecycle.hydrate(form);
    }
  };
}());
