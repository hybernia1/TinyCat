import "../../Ui/assets/runtime/lifecycle.js";
import "../../Ui/assets/form-requests.js";
import "../../Ui/assets/toasts.js";
(function () {
  "use strict";
  var T = window.TinyCat;
  function redirect(data) { if (data.redirect) { window.location.assign(T.urls.local(data.redirect)); } }
  T.lifecycle.register("installation", {
    init: function () {
      T.dom.all("[data-installation-form]").forEach(function (form) {
        T.forms.bind(form, {
          apply: redirect,
          error: function (error, fields) {
            var data = error.data && error.data.data;
            if (data && data.redirect === "/install/recovery") { return redirect(data); }
            var first = Object.keys(fields)[0];
            T.toasts.show((first && fields[first].join(" ")) || error.message, "danger");
            var input = first && form.elements.namedItem(first);
            if (input) { input.focus(); }
          }
        });
      });
    }
  });
}());
