(function (wp, choices) {
  const { createElement: h } = wp.element;
  const { __ } = wp.i18n;
  const { PanelBody, SelectControl, ToggleControl, TextControl } = wp.components;
  wp.blocks.registerBlockType('sme-core/menu', {
    icon: 'food',
    edit({ attributes: a, setAttributes }) {
      const props = wp.blockEditor.useBlockProps();
      const pages = wp.coreData.useEntityRecords('postType', 'page', { per_page: -1, status: 'publish' });
      const select = (key, label, values) => h(SelectControl, {
        label, value: String(a[key]), options: Object.entries(values).map(([value, label]) => ({ value, label })),
        onChange: v => setAttributes({ [key]: key === 'page' ? Number(v) : v })
      });
      const toggle = (key, label) => h(ToggleControl, {
        label, checked: a[key], onChange: value => setAttributes({ [key]: value })
      });
      return h('div', props, h(wp.blockEditor.InspectorControls, {},
        h(PanelBody, { title: __('Menu settings', 'sme-core') },
          select('menu', __('Menu', 'sme-core'), { '': __('Choose a menu', 'sme-core'), ...choices.menus }),
          select('section', __('Section', 'sme-core'), { '': __('All sections', 'sme-core'), ...choices.sections }),
          select('stock', __('Availability', 'sme-core'), { '': __('All visible', 'sme-core'), ...choices.stock }),
          select('layout', __('Layout', 'sme-core'), {
            traditional: __('Traditional menu', 'sme-core'), compact: __('Compact price list', 'sme-core'),
            cards: __('Cards', 'sme-core'), board: __('Drinks board', 'sme-core'), grouped: __('Grouped by section', 'sme-core')
          }),
          toggle('featured', __('Featured only', 'sme-core')),
          toggle('pictures', __('Show pictures', 'sme-core')),
          toggle('details', __('Show details', 'sme-core')),
          h(TextControl, { label: __('Limit (0 for all)', 'sme-core'), type: 'number', min: 0, value: a.limit,
            onChange: v => setAttributes({ limit: Math.max(0, parseInt(v, 10) || 0) }) }),
          select('page', __('Full menu page', 'sme-core'), { 0: __('No link', 'sme-core'),
            ...Object.fromEntries((pages.records || []).map(p => [p.id, p.title.raw || p.title.rendered])) }))),
        a.menu ? h(wp.serverSideRender, { block: 'sme-core/menu', attributes: a }) :
          __('Choose a menu in block settings. Create menus and sections under Menu items.', 'sme-core'));
    },
    save: () => null
  });
})(window.wp, window.smeMenuChoices);
