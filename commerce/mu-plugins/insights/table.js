(() => {
  const input = document.querySelector("#mi-filter");
  if (!input) return;
  const box = input.closest("section");
  const body = box.querySelector("tbody");
  const nav = box.querySelector("#mi-pages");
  const label = document.createElement("span");
  label.setAttribute("role","status");
  let page = 0;
  const control = (text,delta) => {
    const button = document.createElement("button");
    button.className = "button";
    button.textContent = text;
    button.onclick = () => { page += delta; render(); };
    return button;
  };
  const prev = control("Previous",-1);
  const next = control("Next",1);
  nav.append(prev,label,next);
  function render() {
    let index = 0;
    for (const row of body.rows) {
      const match = row.textContent.toLowerCase().includes(input.value.toLowerCase());
      row.hidden = !match || Math.floor(index++ / 20) !== page;
    }
    label.textContent = index ? "Page " + (page+1) + " of " + Math.ceil(index/20) : "No matches";
    prev.disabled = page === 0;
    next.disabled = (page+1)*20 >= index;
  }
  function reset() { page = 0; render(); }
  input.addEventListener("input",reset);
  box.querySelector("thead").addEventListener("click",reset);
  reset();
})();
