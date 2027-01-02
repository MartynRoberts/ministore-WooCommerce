document.querySelectorAll('.sme-trend').forEach(chart => {
  const rows = JSON.parse(chart.dataset.series).sort((a, b) => String(a[0]).localeCompare(String(b[0])));
  if (!rows.length) return;
  const select = chart.querySelector('select');
  const slider = chart.querySelector('input');
  const marker = chart.querySelector('.sme-marker');
  const format = new Intl.NumberFormat(document.documentElement.lang || 'en-GB');
  const date = new Intl.DateTimeFormat(document.documentElement.lang || 'en-GB', {day: 'numeric', month: 'short'});
  const dates = rows.map(([raw]) => {
    const key = String(raw).replaceAll('-', '');
    return date.format(new Date(+key.slice(0,4), +key.slice(4,6) - 1, +key.slice(6)));
  });
  const tick = new Intl.NumberFormat(document.documentElement.lang || 'en-GB', {notation:'compact'});
  const last = rows.length - 1;
  const position = i => last ? i / last : 0.5;
  slider.max = last;
  slider.disabled = !last;
  slider.value = last;
  const previous = JSON.parse(chart.dataset.previous || "[]");
  const compare = chart.querySelector("polyline").cloneNode(false);
  compare.setAttribute("stroke-dasharray","6 5");
  compare.setAttribute("stroke","#595f72");
  chart.querySelector("svg").append(compare);
  let scale, floor;
  const y = n => 1 - (n-floor)/scale;
  const prior = i => previous[i]?.[select.value];
  const value = i => Number(rows[i][select.value]);
  function highlight() {
    const i = Number(slider.value);
    const readout = dates[i] + ' · ' + format.format(value(i)) + (prior(i) == null ? '' : ' \u00b7 ' + previous[i][0] + ' \u00b7 ' + format.format(prior(i)));
    chart.querySelector('output').textContent = readout;
    slider.setAttribute('aria-valuetext', select.selectedOptions[0].text + ', ' + readout);
    marker.style.left = position(i) * 100 + '%';
    marker.style.top = y(value(i)) * 100 + '%';
  }
  function draw() {
    const values = rows.flatMap((_,i)=>[value(i), prior(i) ?? 0]);
    floor = Math.floor(Math.min(0,...values));
    const peak = Math.max(1,...values) - floor;
    const unit = Math.pow(10, Math.floor(Math.log10(peak / 3)));
    scale = Math.ceil(peak / 3 / unit) * unit * 3;
    if (scale < 3) scale = 3;
    const points = rows.map((_, i) => position(i)*600 + ',' + y(value(i))*150).join(' ');
    compare.setAttribute('points', previous.length && rows.every((_,i)=>prior(i)!=null)
      ? rows.map((_,i)=>position(i)*600 + ',' + y(prior(i))*150).join(' ') : '');
    chart.querySelector('polygon').setAttribute('points', last ? '0,150 ' + points + ' 600,150' : '');
    chart.querySelector('polyline').setAttribute('points', points);
    const labels = (selector, values) => chart.querySelector(selector).replaceChildren(...values.map(text => {
      const span = document.createElement('span');
      span.textContent = text;
      return span;
    }));
    labels('.sme-scale', [3,2,1,0].map(i => tick.format(floor+scale*i/3)));
    labels('.sme-axis', Array.from(new Set([0,.25,.5,.75,1].map(n => dates[Math.round(n*last)]))));
    highlight();
  }
  slider.addEventListener('input', highlight);
  function point(event) {
    const box = slider.getBoundingClientRect();
    const index = Math.round((event.clientX - box.left) / box.width * last);
    if (index === slider.valueAsNumber) return;
    slider.value = index;
    highlight();
  }
  slider.addEventListener('pointermove', event => {
    if (event.pointerType === 'mouse' || event.buttons) point(event);
  });
  slider.addEventListener('pointerdown', point);
  select.addEventListener('change', draw);
  draw();
  chart.hidden = false;
});
