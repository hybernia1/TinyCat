import "../runtime/modules.js";
import "../component-builders.js";
(function () {
  "use strict";
  var T = window.TinyCat, U = T.ui;
  T.modules.register("module-packages", {
    modal: function (url, response, id) {
      if (url.pathname === "/api/modules/catalog") {
        var container = T.dom.element("div", { "class": "stack" });
        (response.data.items || []).forEach(function (item) {
          var section = T.dom.element("section", { "class": "stack" });
          section.appendChild(T.dom.element("h3", {}, item.name));
          section.appendChild(T.dom.element("p", {}, item.description));
          if (item.installed_version) { section.appendChild(T.dom.element("p", {}, U.text("modules.catalog.installed") + ": " + item.installed_version)); }
          if (item.action) {
            var form = U.form("/api/modules/catalog/install", "POST");
            form.dataset.confirm = U.text("modules.packages.confirm");
            form.appendChild(U.hidden("id", item.id));
            form.appendChild(U.hidden("version", item.selected_version));
            form.appendChild(U.hidden("revision", response.data.revision));
            form.appendChild(T.dom.element("span", {}, item.selected_version));
            form.appendChild(U.button(item.action === "update" ? "modules.catalog.update" : "modules.packages.install", { type: "submit" }));
            section.appendChild(form);
          } else { section.appendChild(T.dom.element("p", {}, U.text("modules.catalog." + item.reason))); }
          container.appendChild(section);
        });
        if (!container.children.length) { container.appendChild(T.dom.element("p", {}, U.text("modules.catalog.empty"))); }
        return U.dialog(id, "modules.catalog.title", container, false, null, { kind: "content", size: "wide" });
      }
      if (url.pathname !== "/api/modules/packages/creation") { return null; }
      var form = U.form("/api/modules/packages", "POST");
      form.enctype = "multipart/form-data";
      form.dataset.confirm = U.text("modules.packages.confirm");
      form.appendChild(U.field("modules.packages.file", "package", "", "file", { accept: ".zip,application/zip", required: true }));
      form.appendChild(T.dom.element("p", { "class": "help m-0" }, U.text("modules.packages.help")));
      form.appendChild(U.button("modules.packages.install", { type: "submit", disabled: !response.data.permissions.install }));
      return U.adminDialog(id, "modules.packages.upload", form, false);
    }
  });
}());
