/* global wp, miniSearch */
(() => {
  const { createElement: h } = wp.element;
  const { Button, TextControl, TextareaControl, CheckboxControl } = wp.components;
  const { MediaUpload, MediaUploadCheck } = wp.blockEditor;
  const { prefix, admin, url, title, description } = miniSearch;

  function Panel() {
    const meta = wp.data.useSelect(select => select("core/editor").getEditedPostAttribute("meta"), []);
    const { editPost } = wp.data.useDispatch("core/editor");
    const get = key => meta?.[prefix + key] || "";
    const set = key => value => editPost({ meta: { [prefix + key]: value } });
    const field = (key, label, multiline = false) => h(multiline ? TextareaControl : TextControl, {
      label, value: get(key), onChange: set(key), maxLength: 600,
      help: get(key) ? get(key).length + " characters" : "Automatic",
      __nextHasNoMarginBottom: true, __next40pxDefaultSize: true,
    });
    return h(wp.editor.PluginDocumentSettingPanel, { name: "search", title: "Search appearance" },
      h("p", null, "Search preview • results may vary"),
      h("strong", null, get("title") || title), h("div", null, url),
      h("p", null, get("description") || description),
      h("p", null, "Lead with what shoppers can find here. Counts are a guide. Clear fields to restore defaults."),
      field("title", "SEO title"), field("description", "Meta description", true),
      field("socialTitle", "Sharing title"), field("socialDescription", "Sharing description", true),
      h(MediaUploadCheck, null, h(MediaUpload, {
        allowedTypes: ["image/jpeg", "image/png", "image/webp"], value: Number(get("image")),
        onSelect: file => set("image")(String(file.id)),
        render: ({ open }) => h(Button, { variant: "secondary", onClick: open },
          get("image") ? "Change image #" + get("image") : "Choose sharing image"),
      })),
      get("image") && h(Button, { variant: "link", onClick: () => set("image")("") }, "Clear image"),
      admin && h(CheckboxControl, {
        label: "Exclude from search and sitemap", checked: !!get("hidden"),
        onChange: value => set("hidden")(value ? "1" : ""), __nextHasNoMarginBottom: true,
      }),
    );
  }
  wp.plugins.registerPlugin("mini-search", { render: Panel });
})();
