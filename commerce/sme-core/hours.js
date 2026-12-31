(() => {
  'use strict';
  const blocks = [...document.querySelectorAll('.sme-hours[data-endpoint]')];
  if (!blocks.length) return;
  const keys = [...new Set(blocks.map(node => node.dataset.place))];
  let timer, pending, last = 0;
  const put = (node, text) => {
    if (node.textContent !== text) node.textContent = text;
  };
  function update(block, rows) {
    let delay = 300;
    for (const node of block.querySelectorAll('[data-service]')) {
      const row = rows?.[node.dataset.service];
      const valid = row && row.week?.length === 7 && row.refresh > 0;
      put(node.querySelector('[data-status]'), valid ? row.status : block.dataset.failure);
      put(node.querySelector('[data-today]'), valid ? row.today : '');
      if (valid) {
        put(node.querySelector('[data-label]'), row.label);
        delay = Math.min(delay, row.refresh);
      }
      node.querySelectorAll('tr').forEach((tr, i) => {
        if (valid && i === row.weekday) tr.setAttribute('aria-current', 'date');
        else tr.removeAttribute('aria-current');
        if (valid) put(tr.querySelector('td'), row.week[i]);
      });
      node.querySelector('table').hidden = !valid;
      const details = node.querySelector('details');
      if (details) details.hidden = !valid;
    }
    return delay;
  }
  async function refresh() {
    clearTimeout(timer);
    if (document.hidden || pending) return;
    const now = Date.now();
    if (now >= last && now - last < 1000) {
      timer = setTimeout(refresh, 1000 - (now - last));
      return;
    }
    last = now;
    pending = true;
    let delay = 300;
    for (let i = 0; i < keys.length; i += 8) {
      const batch = keys.slice(i, i + 8);
      const url = new URL(blocks[0].dataset.endpoint);
      url.searchParams.set('places', batch.join(','));
      url.searchParams.set('stamp', String(now));
      let places;
      try {
        const response = await fetch(url, { cache: 'no-store', credentials: 'omit', signal: AbortSignal.timeout(8000) });
        if (response.ok) {
          const data = await response.json();
          if (data.stamp === String(now)) places = data.places;
        }
      } catch { /* Unknown status until the next successful read. */ }
      for (const block of blocks) {
        const key = block.dataset.place;
        if (batch.includes(key)) delay = Math.min(delay, update(block, places?.[key]));
      }
      if (!places) delay = Math.min(delay, 60);
    }
    pending = false;
    if (!document.hidden) timer = setTimeout(refresh, Math.max(1000, delay * 1000 - (Date.now() - now)));
  }
  document.addEventListener('visibilitychange', refresh);
  window.addEventListener('pageshow', event => { if (event.persisted) refresh(); });
  refresh();
})();
