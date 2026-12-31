(() => {
  const home = document.querySelector('.sme-home');
  if (!home) return;
  const help = home.querySelector('#sme-editing-help');
  home.querySelector('a[href="#sme-editing-help"]').addEventListener('click', () => {
    help.open = true;
    help.querySelector('summary').focus({ preventScroll: true });
  });
})();
