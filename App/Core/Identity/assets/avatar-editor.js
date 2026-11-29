import "../../Ui/assets/runtime/dom-scope.js";
import "../../Ui/assets/runtime/dom.js";
import "./controller.js";
import "../../Ui/assets/dialogs.js";
import "../../Ui/assets/image-selection.js";
import "../../Ui/assets/toasts.js";
(function () {
  "use strict";
  var TinyCat = window.TinyCat, uploads = new WeakMap();
  var qs = TinyCat.dom.find;
  function initAvatarUploadRoot(root) {
    var input = qs("[data-avatar-upload-input]", root);
    var preview = qs("[data-avatar-upload-preview]", root);
    var empty = qs("[data-avatar-upload-empty]", root);
    var emptyNote = qs("[data-avatar-upload-empty-note]", root);
    var form = root.closest("form");
    var editor = root.closest(".avatar-editor");
    var save = editor ? qs("[data-avatar-save]", root.closest(".modal") || editor) : null;
    var saveLock;
    function syncSave(uploadReady) {
      if (!save) return;
      if (uploadReady && saveLock) { saveLock(); saveLock = null; }
      if (!uploadReady && !saveLock) saveLock = TinyCat.forms.lock(root, [save], false);
    }
    var originalSrc = preview ? String(preview.getAttribute("src") || "") : "";

    if (!input || !preview || root.dataset.avatarUploadReady === "true") {
      return;
    }

    root.dataset.avatarUploadReady = "true";
    if (save) { save.setAttribute("form", form.id); save.disabled = false; syncSave(false); }
    function showOriginal() {
      syncSave(false);
      if (originalSrc) {
        preview.src = originalSrc;
        preview.hidden = false;
      } else {
        preview.removeAttribute("src");
        preview.hidden = true;
      }

      if (empty) {
        empty.hidden = Boolean(originalSrc);
      }

      if (emptyNote) {
        emptyNote.hidden = Boolean(originalSrc);
      }
    }

    preview.addEventListener("error", function () {
      originalSrc = "";
      showOriginal();
    });

    if (preview.complete && preview.getAttribute("src") && preview.naturalWidth < 1) {
      originalSrc = "";
      showOriginal();
    }

    var selection = TinyCat.images.selection(input, root, {
      start: function () { syncSave(false); },
      empty: showOriginal,
      invalid: showOriginal,
      ready: function () {
        syncSave(true);
        if (empty) empty.hidden = true;
        if (emptyNote) emptyNote.hidden = true;
      },
      preview: function (src) { preview.src = src; preview.hidden = false; },
      previewError: showOriginal,
      error: function () { TinyCat.toasts.show(TinyCat.i18n.t("common.image_prepare_failed"), "danger"); showOriginal(); }
    });
    var resetTimer;
    function reset() { selection.cancel(); window.clearTimeout(resetTimer); resetTimer = window.setTimeout(showOriginal, 0); }
    if (form) form.addEventListener("reset", reset);
    uploads.set(root, function () { selection.dispose(); if (saveLock) saveLock(); window.clearTimeout(resetTimer); if (form) form.removeEventListener("reset", reset); });

  }
  TinyCat.accounts.avatarUpload = {
    hydrate: function (root) { TinyCat.dom.includingRoot("[data-avatar-upload]", root).forEach(initAvatarUploadRoot); },
    dispose: function (root) {
      var nodes = TinyCat.dom.includingRoot("[data-avatar-upload]", root);
      nodes.forEach(function (node) { var cleanup = uploads.get(node); if (cleanup) { cleanup(); uploads.delete(node); } });
    }
  };
}());
