(function (wp) {
	'use strict';
	const { createElement: h } = wp.element;
	const { __ } = wp.i18n;
	const ServerSideRender = wp.serverSideRender;
	const places = window.smeHoursChoices || {};
	const displays = [
		{ value: 'hours', label: __('Hours table', 'sme-core') },
		{ value: 'live', label: __('Live status', 'sme-core') },
		{ value: 'today', label: __('Today information strip', 'sme-core') },
		{ value: 'details', label: __('Contact details and hours', 'sme-core') },
		{ value: 'form', label: __('Enquiry form', 'sme-core') },
		{ value: 'reservations', label: __('Reservations', 'sme-core') },
		{ value: 'cta', label: __('Customer action', 'sme-core') },
		{ value: 'mobile', label: __('Mobile action', 'sme-core') },
		{ value: 'branches', label: __('Branch addresses', 'sme-core') },
		{ value: 'header', label: __('Header contact button', 'sme-core') },
		{ value: 'footer', label: __('Footer and company details', 'sme-core') },
	];
	wp.blocks.registerBlockType('sme-core/business', {
		edit: ({ attributes, setAttributes, isSelected }) => h('div', wp.blockEditor.useBlockProps(),
			h(wp.blockEditor.InspectorControls, {},
				h(wp.components.PanelBody, { title: __('Business information', 'sme-core') },
					h(wp.components.SelectControl, {
						label: __('Display', 'sme-core'),
						value: attributes.view,
						options: displays,
						onChange: (view) => setAttributes({ view }),
					}),
					['cta', 'header', 'mobile'].includes(attributes.view) && h(wp.components.SelectControl, {
						label: __('Customer action', 'sme-core'), value: attributes.actionId,
						options: [
							{ value: 'primary', label: __('Primary', 'sme-core') },
							{ value: 'secondary', label: __('Secondary', 'sme-core') },
							...Object.entries(window.smeActionChoices || {}).map(([value, label]) => ({ value, label: label + ' (' + value + ')' })),
						],
						onChange: actionId => setAttributes({ actionId }),
					}),
					['hours', 'live', 'today'].includes(attributes.view) && h(wp.element.Fragment, {},
						h(wp.components.SelectControl, {
							label: __('Location', 'sme-core'), value: attributes.location,
							options: Object.entries(places).map(([value, place]) => ({ value, label: place.name })),
							onChange: location => setAttributes({ location, service: 'primary' }),
						}),
						h(wp.components.SelectControl, {
							label: __('Schedule', 'sme-core'), value: attributes.service,
							options: Object.entries(places[attributes.location]?.services || {}).map(([value, label]) => ({ value, label })),
							onChange: service => setAttributes({ service }),
						}),
						h(wp.components.ToggleControl, {
							label: __('Show contact and directions', 'sme-core'), checked: attributes.actions,
							onChange: actions => setAttributes({ actions }),
						})
					))),
			isSelected && h('div', { className: 'sme-business-source' },
				__('Shared business information. ', 'sme-core'),
				window.smeBusinessEditorUrl
					? h('a', { href: window.smeBusinessEditorUrl, target: '_blank', rel: 'noopener noreferrer' },
						__('Edit business details in a new tab ↗', 'sme-core'))
					: __('Ask an administrator to update these details.', 'sme-core')),
			h(ServerSideRender, {
				block: 'sme-core/business',
				attributes,
				EmptyResponsePlaceholder: () => h(wp.components.Notice, { isDismissible: false },
					__('Add public details in Business details to display this block.', 'sme-core')),
			})
		),
		save: () => null,
	});
})(window.wp);
