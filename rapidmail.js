/**
 * Frontend bridge: Aleno -> WordPress AJAX -> RapidMail
 *
 * Flow:
 * 1) Listen for Aleno's "reservation-booked" event.
 * 2) Continue only when newsletter consent is true.
 * 3) Send the payload to WordPress AJAX action: dl_ajax_rapidmail.
 */
export function initRapidMail() {
  const ajaxUrl = window.sitesettings?.ajax_url;

  if (!ajaxUrl) {
    console.error('RapidMail: Missing window.sitesettings.ajax_url');
    return;
  }

  if (typeof alenoPopup === 'undefined' || typeof alenoPopup.on !== 'function') {
    console.warn('RapidMail: alenoPopup is not available on this page.');
    return;
  }

  alenoPopup.on('reservation-booked', function (event) {
    // Respect explicit user consent from the Aleno booking form.
    if (!event?.newsletterConfirmed) {
      return;
    }

    sendRapidMailPayload(event);
  });

  /**
   * Sends the reservation payload to a WordPress backend handler.
   *
   * @param {Object} payload Aleno reservation/customer data.
   */
  function sendRapidMailPayload(payload) {
    jQuery.ajax({
      method: 'POST',
      url: ajaxUrl,
      dataType: 'json',
      data: {
        action: 'dl_ajax_rapidmail',
        nonce: window.sitesettings?.nonce,
        ...payload,
      },
      error: function (xhr, status, error) {
        console.error('RapidMail AJAX error:', status, error, xhr?.responseText);
      },
    });
  }
}
