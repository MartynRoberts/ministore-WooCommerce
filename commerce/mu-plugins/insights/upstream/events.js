(() => {
  if (window.wiListening || !window.wiEvents) return;
  window.wiListening = true;
  const {names, forms} = window.wiEvents;
  const recent = new Map();
  function send(kind, key) {
    if (key?.closest?.('[data-wi-ignore]') || !Object.hasOwn(names, kind) || typeof window.gtag !== 'function' ||
        typeof window.wiAnalyticsAllowed !== 'function' || window.wiAnalyticsAllowed() !== true) return;
    if (Date.now() - (recent.get(key) || 0) < 1500) return;
    recent.set(key, Date.now());
    window.gtag('event', names[kind], {page_location: location.origin + '/', page_title: 'Website', page_referrer: ''});
  }
  function views() {
    for (const kind of ['menu', 'event']) {
      if (document.querySelector('[data-wi-view="' + kind + '"]')) send(kind, kind);
    }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', views);
  else views();
  document.addEventListener('click', e => {
    const link = e.target.closest?.('a[href], summary[data-wi-click]');
    if (!link || !e.isTrusted || link.closest('[data-wi-ignore]')) return;
    if (link.matches('summary') && link.parentElement.open) return;
    const action = link.dataset.wiClick;
    const download = link.closest('.sme-menu-download') && link.hasAttribute('download');
    const kind = link.protocol === 'tel:' ? 'phone' : link.protocol === 'mailto:' ? 'email' :
      ['wa.me','api.whatsapp.com','web.whatsapp.com'].includes(link.hostname) ? 'whatsapp' :
      download ? 'download' : ['route', 'reserve', 'ticket'].includes(action) ? action : '';
    if (kind) send(kind, kind);
  });
  if (forms.includes('cf7')) document.addEventListener('wpcf7mailsent', e => send('enquiry', e.target));
  function bind() {
    if (!window.jQuery) return;
    const doc = window.jQuery(document);
    if (forms.includes('wp')) doc.on('wpformsAjaxSubmitSuccess', e => send('enquiry', e.target));
    if (forms.includes('gravity')) doc.on('gform_confirmation_loaded', (e,id) => send('enquiry', 'gravity-' + id));
    if (forms.includes('fluent')) doc.on('fluentform_submission_success', e => send('enquiry', e.target));
    if (forms.includes('elementor')) doc.on('submit_success', '.elementor-form', e => send('enquiry', e.target));
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', bind);
  else bind();
})();
