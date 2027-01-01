/* global wp, miniHome */
(() => {
  const { createElement: h, Fragment } = wp.element;
  const { InspectorControls, MediaUpload, MediaUploadCheck, useBlockProps } = wp.blockEditor;
  const { Button, ComboboxControl, PanelBody, Notice } = wp.components;
  const { categories, products } = miniHome;

  function guidance() {
    return h("p", null, "Edit text directly on the page. Blank text uses the original copy. Use JPEG, PNG or WebP images.");
  }

  function copy(label, value, onChange, className = "") {
    return h("input", {
      type: "text", className: "mini-copy " + className, value: value || "",
      "aria-label": label, maxLength: 80, placeholder: label,
      onChange: event => onChange(event.target.value),
    });
  }

  function destination(label, value, onChange, fallback = "All products") {
    const available = categories.some(item => item.value === value);
    return h(ComboboxControl, {
      label, value: available ? value : 0,
      options: [{ label: fallback, value: 0 }, ...categories],
      onChange: id => onChange(Number(id)),
      help: value && !available ? "Category unavailable. Choose a replacement." : undefined,
      __next40pxDefaultSize: true,
    });
  }

  function order(items, index, change, label, removable = true) {
    const move = delta => {
      const next = items.slice();
      next.splice(index + delta, 0, ...next.splice(index, 1));
      change(next);
    };
    return h("div", { className: "mini-order" },
      h(Button, { icon: "arrow-up-alt2", label: "Move " + label + " earlier",
        disabled: index === 0, onClick: () => move(-1) }),
      h(Button, { icon: "arrow-down-alt2", label: "Move " + label + " later",
        disabled: index === items.length - 1, onClick: () => move(1) }),
      removable && h(Button, { icon: "no-alt", label: "Remove " + label,
        onClick: () => change(items.filter((_, i) => i !== index)) }),
    );
  }

  function Photo({ id, label, change, children, className }) {
    const image = wp.data.useSelect(select => id ? select("core").getMedia(id) : null, [id]);
    return h("div", { className: "mini-photo " + className },
      image?.source_url && h("img", { src: image.source_url, alt: "" }),
      h("div", { className: "mini-overlay" }, children),
      (!id || image === null) && h("span", { className: "mini-missing" }, "Missing image. The store will use the original."),
      h(MediaUploadCheck, null, h(MediaUpload, {
        allowedTypes: ["image/jpeg", "image/png", "image/webp"], value: id,
        onSelect: media => change(media.id),
        render: ({ open }) => h(Button, {
          variant: "secondary", icon: "format-image", onClick: open,
          label: "Choose " + label + " image", className: "mini-replace",
        }, image ? "Replace image" : "Choose image"),
      })),
    );
  }

  function Hero({ attributes: a, setAttributes: set }) {
    return h(Fragment, null,
      h(InspectorControls, null, h(PanelBody, { title: "Hero button" },
        guidance(), destination("Hero destination", a.destination, destination => set({ destination })))),
      h(Photo, { id: a.hero, label: "hero", className: "mini-hero", change: hero => set({ hero }) },
        h("strong", null, "MINI"), h("span", null, "STORE"),
        copy("Hero tagline", a.tagline, tagline => set({ tagline }), "mini-tagline"),
        copy("Hero button", a.button, button => set({ button }), "mini-button"),
      ),
    );
  }

  function Carousel({ attributes: a, setAttributes: set, name }) {
    const featured = name === "ministore/featured";
    const list = featured ? products : categories;
    const field = featured ? "products" : "categories";
    const limit = featured ? 10 : 8;
    const ids = a[field] || [];
    const change = values => set({ [field]: values });
    const selected = ids.map(id => list.find(item => item.value === id));
    const cards = selected.filter(Boolean);
    const heading = featured ? "featured" : "popular";
    return h(Fragment, null,
      h(InspectorControls, null, h(PanelBody, { title: featured ? "Featured products" : "Popular categories" },
        guidance(),
        featured && destination("View all destination", a.viewDestination, viewDestination => set({ viewDestination })),
        h("p", null, ids.length + " of " + limit + " selected"),
        ids.length < limit && h(ComboboxControl, {
          label: featured ? "Add product" : "Add category",
          value: null, options: list.filter(item => !ids.includes(item.value)),
          onChange: id => { if (id) change([...ids, Number(id)]); },
          __next40pxDefaultSize: true,
        }),
        !cards.length && h(Notice, { status: "info", isDismissible: false }, "The store uses the default selection until you choose available items."),
        selected.map((item, i) => h("div", { className: "mini-row", key: ids[i] },
          item?.photo && h("img", { width: 32, height: 32, src: item.photo, alt: "" }),
          h("span", null, item?.label || "Unavailable — remove or replace"),
          order(ids, i, change, item?.label || "unavailable item"),
        )),
      )),
      h("div", { className: "mini-heading" },
        copy(featured ? "Featured products heading" : "Popular categories heading", a[heading],
          value => set({ [heading]: value })),
        featured && copy("View all label", a.view, view => set({ view }), "mini-link"),
      ),
      h("div", { className: "mini-track", tabIndex: 0, role: "group", "aria-label": a[heading] },
        (cards.length ? cards : list.slice(0, limit)).map(item =>
          h("div", { className: "mini-card", key: item.value },
            item.photo && h("img", { src: item.photo, alt: "", loading: "lazy" }),
            h("b", null, item.label),
            featured ? item.price : copy("Category button", a.categoryButton, categoryButton => set({ categoryButton })),
          )),
      ),
    );
  }

  function Tiles({ attributes: a, setAttributes: set }) {
    const update = (index, patch) => set({ tiles: a.tiles.map((tile, i) => i === index ? { ...tile, ...patch } : tile) });
    return h(Fragment, null,
      h(InspectorControls, null, h(PanelBody, { title: "Promotional tiles" },
        guidance(),
        h("p", null, "The heading is for screen readers. All tiles share one button label."),
        a.tiles.map((tile, i) => h("div", { key: i },
          order(a.tiles, i, tiles => set({ tiles }), tile.title || "tile", false),
          destination((i + 1) + ". " + (tile.title || "Tile") + " destination", tile.category,
            category => update(i, { category }), "Original category"),
        )),
      )),
      h("div", { className: "mini-heading" },
        copy("Promotional section heading", a.promotions, promotions => set({ promotions }))),
      h("div", { className: "mini-grid" }, a.tiles.map((tile, i) =>
        h(Photo, { id: tile.image, key: i, label: "tile " + (i + 1),
          className: "mini-tile", change: image => update(i, { image }) },
          copy("Tile " + (i + 1) + " title", tile.title, title => update(i, { title })),
          copy("Promotion button", a.shop, shop => set({ shop }), "mini-button"),
        ))),
    );
  }

  for (const [section, Section] of Object.entries({
    hero: Hero, categories: Carousel, promotions: Tiles, featured: Carousel,
  })) {
    wp.blocks.registerBlockType("ministore/" + section, {
      edit: function Edit(props) {
        return h("section", useBlockProps({ className: "mini-section" }), h(Section, props));
      },
      save: () => null,
    });
  }
})();
