(function (wp) {
  const { createElement: h } = wp.element;
  const { __ } = wp.i18n;
  const { PanelBody, RangeControl, SelectControl, TextControl, ToggleControl } = wp.components;
  wp.blocks.registerBlockType('sme-core/events', {
    icon: 'calendar-alt',
    edit({ attributes: a, setAttributes }) {
      const control = (Component, key, label, props) => h(Component, {
        label, value: a[key], onChange: v => setAttributes({ [key]: v }), ...props
      });
      return h('div', wp.blockEditor.useBlockProps(),
        h(wp.blockEditor.InspectorControls, {},
          h(PanelBody, { title: __('Event settings', 'sme-core') },
            control(SelectControl, 'layout', __('Display', 'sme-core'), {
              options: Object.entries({
                upcoming: __('Upcoming', 'sme-core'), grouped: __('Grouped by day', 'sme-core'),
                compact: __('Compact', 'sme-core'), cards: __('Cards', 'sme-core'),
                featured: __('Featured only', 'sme-core'), detail: __('Detail', 'sme-core')
              }).map(([value, label]) => ({ value, label }))
            }),
            control(RangeControl, 'days', __('Days including today', 'sme-core'), { min: 1, max: 90 }),
            control(RangeControl, 'limit', __('Maximum dates', 'sme-core'), { min: 1, max: 50 }),
            control(ToggleControl, 'filters', __('Show category links', 'sme-core'), { checked: a.filters }),
            control(TextControl, 'event', __('Event ID (0 for all)', 'sme-core'), {
              type: 'number', min: 0, onChange: v => setAttributes({ event: Math.max(0, parseInt(v, 10) || 0) })
            }))),
        h(wp.serverSideRender, { block: 'sme-core/events', attributes: a }));
    },
    save: () => null
  });
})(window.wp);
