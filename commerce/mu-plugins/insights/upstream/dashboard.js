(() => {
  const root = document.querySelector('.wi');
  if (!root) return;
  const range = root.querySelector('[name=range]');
  if (range) {
    const toggle = () => range.form.querySelectorAll('[type=date]').forEach(field => {
      field.closest('label').hidden = field.disabled = range.value !== 'custom';
      field.required = !field.disabled;
    });
    range.addEventListener('change', toggle);
    toggle();
  }
  root.querySelectorAll('form').forEach(form => form.addEventListener('submit', () => {
    root.setAttribute('aria-busy', 'true');
    const status = document.createElement('p');
    status.setAttribute('role', 'status');
    status.textContent = 'Updating…';
    form.prepend(status);
  }));
  const numeric = text => Number(text.replace(/[^0-9.-]/g, ''));
  root.querySelectorAll('.wi-table table').forEach(table => {
    const body = table.tBodies[0];
    if (!body.rows.length) return;
    const more = document.createElement('button');
    let expanded = false;
    const update = () => {
      Array.from(body.rows).forEach((row,i) => row.hidden = !expanded && i >= 6);
      more.textContent = expanded ? 'Show fewer' : 'Show all ' + body.rows.length;
      more.setAttribute('aria-expanded', String(expanded));
    };
    table.querySelectorAll('th').forEach((th,i) => {
      const button = document.createElement('button');
      button.textContent = th.textContent + ' ↕';
      th.replaceChildren(button);
      button.onclick = () => {
        const asc = th.getAttribute('aria-sort') !== 'ascending';
        table.querySelectorAll('th').forEach(t => t.removeAttribute('aria-sort'));
        th.setAttribute('aria-sort', asc ? 'ascending' : 'descending');
        const read = row => row.cells[i].dataset.value ?? row.cells[i].textContent;
        const compare = (a,b) => i && !/[a-z]/i.test(read(a)+read(b)) ? numeric(read(a))-numeric(read(b)) : read(a).localeCompare(read(b));
        Array.from(body.rows).sort((a,b) => (asc?1:-1)*compare(a,b)).forEach(row => body.append(row));
        update();
      };
    });
    if (body.rows.length > 6 && !table.closest('section')?.querySelector('#mi-filter')) {
      table.after(more);
      more.onclick = () => { expanded = !expanded; update(); };
      update();
    }
  });
})();
