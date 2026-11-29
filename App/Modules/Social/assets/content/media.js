import "../../../../Core/Ui/assets/runtime/dom-scope.js";
import "../../../../Core/Ui/assets/runtime/i18n.js";
import "../../../../Core/Ui/assets/runtime/dom.js";
import "../../../../Core/Ui/assets/runtime/navigation.js";
import "./runtime.js";
import "../../../../Core/Ui/assets/image-selection.js";
import "../../../../Core/Ui/assets/toasts.js";
(function () {
  "use strict";
  var TinyCat = window.TinyCat, uploads = new WeakMap();
  var qs = TinyCat.dom.find;
  var compactUrl = TinyCat.navigation.compact;
  function markStatusLinkImage(image, ready) {
    if (!image) return;
    var media = image.closest ? image.closest("[data-status-link-media]") : null;
    var card = image.closest ? image.closest(".status-link-card") : null;
    var fallback = media ? qs("[data-status-link-fallback]", media) : null;
    image.hidden = !ready;
    image.dataset.statusLinkImageMissing = String(!ready);
    if (card) {
      card.classList.toggle("is-image-missing", !ready);
      card.classList.toggle("is-image-ready", ready);
    }
    if (fallback) fallback.hidden = ready;
  }
  function linkImageMissing(image) { markStatusLinkImage(image, false); }
  function linkImageReady(image) { markStatusLinkImage(image, true); }
  function initStatusLinkImageRoot(image) {
    if (!image || image.dataset.statusLinkImageReady === "true") {
      return;
    }

    image.dataset.statusLinkImageReady = "true";
    image.addEventListener("load", function () {
      linkImageReady(image);
    });
    image.addEventListener("error", function () {
      linkImageMissing(image);
    });

    if (image.complete) {
      if (image.naturalWidth > 0) {
        linkImageReady(image);
      } else {
        linkImageMissing(image);
      }
    }
  }
  function allowedStatusVideoUrl(value, expectedOrigin) {
    var url;

    try {
      url = new URL(String(value || ""), window.location.href);
    } catch (error) {
      return "";
    }

    if (url.protocol !== "https:" || url.username || url.password || !expectedOrigin || url.origin !== expectedOrigin) {
      return "";
    }

    return url.href;
  }
  function initStatusVideoRoot(root) {
    var button;
    var embedUrl;
    var audioUrl = "";
    var data = root && root.dataset;

    if (!root || data.statusVideoReady === "true") {
      return;
    }

    button = qs("[data-status-video-load]", root);
    embedUrl = allowedStatusVideoUrl(data.embedUrl || "", data.embedOrigin || "");
    if (data.cardKind === "audio" && data.audioUrl) {
      try { audioUrl = allowedStatusVideoUrl(data.audioUrl, new URL(data.audioUrl).origin); }
      catch (_) { /* Invalid recordings keep their source link. */ }
    }

    if (!button || (!embedUrl && !audioUrl)) {
      return;
    }

    data.statusVideoReady = "true";
    button.addEventListener("click", function () {
      if (audioUrl) {
        var player = TinyCat.dom.element("audio", { "class": "status-audio-player", controls: true, preload: "none", src: audioUrl, "aria-label": button.getAttribute("aria-label") || "" });
        (qs("[data-status-video-mount]", root) || root).replaceChildren(player);
        var playback = player.play();
        if (playback && playback.catch) playback.catch(function () {});
        return;
      }
      var iframe = document.createElement("iframe");
      var url = new URL(embedUrl);

      var autoplayParam = data.embedAutoplayParam || "autoplay";
      if (/^[a-z_]+$/.test(autoplayParam)) {
        url.searchParams.set(autoplayParam, data.embedAutoplayValue || "1");
      }
      if (data.cardKind !== "audio") {
        url.searchParams.set("playsinline", "1");
      }
      if (data.embedWidthParam && /^[a-z_]+$/.test(data.embedWidthParam)) {
        url.searchParams.set(data.embedWidthParam, String(Math.max(220, Math.min(1280, Math.round(root.getBoundingClientRect().width)))));
      }

      iframe.className = "status-video-frame";
      iframe.title = button.getAttribute("aria-label") || "";
      if (data.cardKind === "audio") {
        iframe.height = String(Math.max(80, Math.min(600, Number(data.embedHeight) || 166)));
      }
      iframe.src = url.href;
      iframe.loading = "lazy";
      iframe.referrerPolicy = "strict-origin-when-cross-origin";
      iframe.allow = data.cardKind === "audio" ? "autoplay" : "accelerometer; autoplay; encrypted-media; gyroscope; picture-in-picture; web-share";
      iframe.allowFullscreen = data.cardKind !== "audio";
      (qs("[data-status-video-mount]", root) || root).replaceChildren(iframe);
    });
  }
  function disposeImages(root) {
    var images = TinyCat.dom.includingRoot("[data-status-image]", root);
    images.forEach(function (image) { var cleanup = uploads.get(image); if (cleanup) { cleanup(); uploads.delete(image); } });
  }
  function dispose(root) {
    var players = TinyCat.dom.includingRoot("audio.status-audio-player", root);players.forEach(function (player) {
      player.pause();
      player.removeAttribute("src");
      player.load();
    });
  }
  function initStatusImageRoot(root) {
    var input = qs("[data-status-image-input]", root);
    var preview = qs("[data-status-image-preview]", root);
    var previewWrap = qs("[data-status-image-preview-wrap]", root);
    var picker = qs("[data-status-image-picker]", root);
    var removeButton = qs("[data-status-image-remove]", root);
    var removeInput = qs("[data-status-image-remove-input]", root);
    var altWrap = qs("[data-status-image-alt-wrap]", root);
    var originalSrc = preview ? String(preview.getAttribute("src") || "") : "";
    var originalAlt = preview ? String(preview.getAttribute("alt") || "") : "";

    if (!input || !preview || root.dataset.statusImageReady === "true") {
      return;
    }

    root.dataset.statusImageReady = "true";
    function showOriginal() {
      previewWrap.hidden = !originalSrc;
      preview.hidden = !originalSrc;
      if (originalSrc) {
        preview.src = originalSrc;
      } else {
        preview.removeAttribute("src");
      }
      preview.alt = originalAlt;
      if (altWrap) {
        altWrap.hidden = !originalSrc;
      }
      if (picker) {
        picker.hidden = Boolean(originalSrc);
      }
    }

    function showFile() {
      preview.removeAttribute("src");
      preview.alt = "";
      preview.hidden = false;
      previewWrap.hidden = false;
      if (altWrap) {
        altWrap.hidden = false;
      }
      if (removeInput) {
        removeInput.value = "0";
      }
      if (picker) {
        picker.hidden = true;
      }

    }
    function invalid() {
      input.value = "";
      TinyCat.toasts.show(TinyCat.i18n.t("account.messages.status_image_invalid", { size: Math.round(Number(input.dataset.clientImageMaxBytes || 26214400) / 1024) }), "danger");
      showOriginal();
    }
    var selection = TinyCat.images.selection(input, root, {
      empty: showOriginal, invalid: invalid, error: invalid, ready: showFile,
      preview: function (src) { preview.src = src; preview.alt = originalAlt; },
      previewError: function () { preview.hidden = true; previewWrap.hidden = true; if (picker) picker.hidden = false; }
    });
    var form = root.closest("form"), resetTimer;
    function reset() {
      selection.cancel();
      window.clearTimeout(resetTimer);
      resetTimer = window.setTimeout(showOriginal, 0);
    }
    if (form) form.addEventListener("reset", reset);
    uploads.set(root, function () { selection.dispose(); window.clearTimeout(resetTimer); if (form) form.removeEventListener("reset", reset); });

    if (removeButton) {
      removeButton.addEventListener("click", function () {
        selection.cancel();
        input.value = "";
        preview.removeAttribute("src");
        preview.hidden = true;
        previewWrap.hidden = true;
        if (altWrap) {
          altWrap.hidden = true;
        }
        if (removeInput) {
          removeInput.value = "1";
        }
        if (picker) {
          picker.hidden = false;
        }
      });
    }


  }
  TinyCat.publishing.controllers.media = { dispose: dispose, disposeImages: disposeImages, markStatusLinkImageMissing: linkImageMissing, markStatusLinkImageReady: linkImageReady, initStatusLinkImageRoot: initStatusLinkImageRoot, allowedStatusVideoUrl: allowedStatusVideoUrl, initStatusVideoRoot: initStatusVideoRoot, initStatusImageRoot: initStatusImageRoot };
}());
