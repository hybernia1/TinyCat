import "./image-uploads.js";
(function () {
  "use strict";
  var TinyCat = window.TinyCat;
  TinyCat.images.selection = function (input, root, handlers) {
    var revision = 0, reader = null, disposed = false;
    function cancel() { revision++; if (reader) { reader.abort(); reader = null; } }
    function current(id) { return !disposed && root.isConnected !== false && id === revision; }
    async function change() {
      cancel();
      var id = revision, file = input.files && input.files[0];
      if (handlers.start) handlers.start();
      if (!file) { handlers.empty(); return; }
      if (["image/png", "image/jpeg", "image/webp"].indexOf(file.type) === -1) { handlers.invalid(); return; }
      try {
        var prepared = await TinyCat.images.prepare(input, file);
        if (!current(id)) return;
        TinyCat.images.replace(input, prepared);
        handlers.ready();
        var previewReader = reader = new FileReader();
        previewReader.addEventListener("load", function () {
          if (current(id) && typeof previewReader.result === "string") handlers.preview(previewReader.result);
        });
        previewReader.addEventListener("error", function () { if (current(id)) handlers.previewError(); });
        previewReader.readAsDataURL(prepared);
      } catch (error) { if (current(id)) { input.value = ""; handlers.error(); } }
    }
    input.addEventListener("change", change);
    return { cancel: cancel, dispose: function () { disposed = true; cancel(); input.removeEventListener("change", change); } };
  };
}());
