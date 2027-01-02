/* global wp */
document.querySelectorAll(".mini-pick").forEach(button => {
  const input = button.previousElementSibling;
  const clear = button.nextElementSibling;
  function select(id, title) {
    input.value = id;
    clear.nextElementSibling.textContent = title;
    button.focus();
  }
  clear.addEventListener("click", () => select("", "Automatic"));
  button.addEventListener("click", () => {
    const picker = wp.media({
      title: "Choose a public JPEG, PNG or WebP image",
      library: { type: ["image/jpeg", "image/png", "image/webp"] },
      multiple: false,
    });
    picker.on("select", () => {
      const file = picker.state().get("selection").first();
      select(file.id, file.get("title"));
    });
    picker.open();
  });
});
