(() => {
  const type = document.querySelector('#sme-menu select[name="item[type]"]');
  if (!type) return;
  function update() {
    document.querySelectorAll('#sme-menu [data-types]').forEach(row => {
      row.hidden = !!row.dataset.types && !row.dataset.types.split(' ').includes(type.value);
    });
  }
  type.addEventListener('change', update);
  update();
})();
