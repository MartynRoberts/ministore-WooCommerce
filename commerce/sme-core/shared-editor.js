(function (wp) {
  const { createElement: h } = wp.element;
  const { __ } = wp.i18n;
  const { PanelBody, SelectControl, CheckboxControl, ToggleControl, Notice } = wp.components;
  for (const { name, icon, options } of window.smeShared || []) {
    wp.blocks.registerBlockType(name, {
      icon,
      edit({ attributes: a, setAttributes }) {
        const choices = [...options];
        for (const id of a.selection) {
          if (!choices.some(item => item.id === id)) choices.push({ id, title: __('Unavailable record', 'sme-core') });
        }
        const categories = new Set([a.category, ...options.map(item => item.category)].filter(Boolean));
        return h('div', wp.blockEditor.useBlockProps(),
          h(wp.blockEditor.InspectorControls, {},
            h(PanelBody, { title: __('Display settings', 'sme-core') },
              name === 'sme-core/testimonials' && h(SelectControl, {
                label: __('Layout', 'sme-core'), value: a.layout, onChange: layout => setAttributes({ layout }),
                options: [
                  { value: 'grid', label: __('Grid', 'sme-core') },
                  { value: 'single', label: __('Single', 'sme-core') },
                  { value: 'carousel', label: __('Manual carousel', 'sme-core') }
                ]
              }),
              name === 'sme-core/testimonials' && h(ToggleControl, {
                label: __('Featured only', 'sme-core'), checked: a.featured, onChange: featured => setAttributes({ featured })
              }),
              name === 'sme-core/faqs' && h(SelectControl, {
                label: __('Category', 'sme-core'), value: a.category, onChange: category => setAttributes({ category }),
                options: [{ value: '', label: __('All categories', 'sme-core') },
                  ...Array.from(categories, value => ({ value, label: value }))]
              }),
              h('p', {}, __('Tick records in display order. Leave all unticked to use the full list.', 'sme-core')),
              ...choices.map(({ id, title }) => h(CheckboxControl, {
                key: id, label: (a.selection.includes(id) ? (a.selection.indexOf(id) + 1) + '. ' : '') + title,
                checked: a.selection.includes(id),
                onChange: checked => setAttributes({ selection: checked ? [...a.selection, id] : a.selection.filter(i => i !== id) })
              })))),
          h(wp.serverSideRender, { block: name, attributes: a,
            EmptyResponsePlaceholder: () => h(Notice, { isDismissible: false }, __('No matching records ready to display. Check publication and filters.', 'sme-core'))
          }));
      },
      save: () => null
    });
  }
})(window.wp);
