function escapeHtmlAttribute(value: string): string {
    return value
        .replace(/&/g, '&amp;')
        .replace(/"/g, '&quot;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');
}

export function formEmbedUrl(slug: string): string {
    const origin =
        typeof window !== 'undefined'
            ? window.location.origin
            : 'https://daftar.almiratravel.co.id';

    return `${origin}/forms/${slug}?embed=1`;
}

/**
 * Snippet iframe + listener untuk landing page WordPress:
 * - auto-height via postMessage resize;
 * - push Almira.FormSubmitted (+ meta_event) ke dataLayer WordPress (GTM);
 * - panggil fbq trackCustom/track sesuai event submit form dengan eventID.
 */
export function buildFormEmbedSnippet(slug: string, name: string): string {
    const origin =
        typeof window !== 'undefined'
            ? window.location.origin
            : 'https://daftar.almiratravel.co.id';
    const embedUrl = formEmbedUrl(slug);
    const frameId = `almira-form-${slug}`;
    const title = escapeHtmlAttribute(name || 'Form');

    return `<iframe
  id="${frameId}"
  src="${embedUrl}"
  title="${title}"
  style="width:100%;border:0;display:block;height:640px;"
  loading="lazy"
></iframe>
<script>
(function () {
  var origin = ${JSON.stringify(origin)};
  var frame = document.getElementById(${JSON.stringify(frameId)});
  if (!frame) return;
  var postToFrame = function (payload) {
    if (!frame.contentWindow) return;
    try {
      frame.contentWindow.postMessage(payload, origin);
    } catch (error) {
      // iframe belum siap/belum selesai navigasi; kirim ulang saat load atau request child.
    }
  };
  var requestHeight = function () {
    postToFrame({ source: "almira-form-parent", type: "request-height" });
  };
  var sendPageUrl = function () {
    postToFrame({ source: "almira-form-parent", type: "page-url", url: window.location.href });
  };
  window.addEventListener("message", function (event) {
    if (event.origin !== origin || event.source !== frame.contentWindow) return;
    var data = event.data;
    if (!data || data.source !== "almira-form") return;
    if (data.type === "request-parent-url") {
      sendPageUrl();
      return;
    }
    if (data.type === "resize" && typeof data.height === "number" && isFinite(data.height)) {
      frame.style.height = Math.ceil(data.height) + "px";
    }
    if (data.type === "submitted") {
      var metaEvent = typeof data.meta_event === "string" && data.meta_event !== "" ? data.meta_event : "Almira.FormSubmitted";
      var metaCustom = data.meta_custom === true || metaEvent === "Almira.FormSubmitted";
      window.dataLayer = window.dataLayer || [];
      window.dataLayer.push({
        event: "Almira.FormSubmitted",
        event_id: data.event_id,
        form_id: data.form_id,
        form_slug: data.form_slug,
        form_name: data.form_name,
        meta_event: metaEvent
      });
      if (typeof window.fbq === "function") {
        var payload = { form_id: data.form_id, form_slug: data.form_slug, form_name: data.form_name };
        if (metaCustom) {
          window.fbq("trackCustom", metaEvent, payload, { eventID: data.event_id });
        } else {
          window.fbq("track", metaEvent, payload, { eventID: data.event_id });
        }
      }
    }
  });
  frame.addEventListener("load", function () {
    requestHeight();
    sendPageUrl();
  });
})();
</script>`;
}
