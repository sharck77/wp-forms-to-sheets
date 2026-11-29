(function (blocks, element, blockEditor, components, serverSideRender, i18n) {
	var el = element.createElement;
	var __ = i18n.__;
	var InspectorControls = blockEditor.InspectorControls;
	var PanelBody = components.PanelBody;
	var RangeControl = components.RangeControl;
	var useBlockProps = blockEditor.useBlockProps;
	var Ssr = serverSideRender.default || serverSideRender;

	blocks.registerBlockType('ftsw/status-widget', {
		edit: function (props) {
			var days = props.attributes.days || 7;
			var blockProps = useBlockProps({ className: 'ftsw-status-widget-editor' });

			return el(
				'div',
				blockProps,
				el(
					InspectorControls,
					{},
					el(
						PanelBody,
						{ title: __('Status widget', 'forms-to-sheets-webhook'), initialOpen: true },
						el(RangeControl, {
							label: __('Days to include', 'forms-to-sheets-webhook'),
							value: days,
							min: 1,
							max: 90,
							onChange: function (value) {
								props.setAttributes({ days: value || 7 });
							}
						})
					)
				),
				Ssr
					? el(Ssr, {
							block: 'ftsw/status-widget',
							attributes: props.attributes
					  })
					: el('p', {}, __('Forms to Sheets status widget', 'forms-to-sheets-webhook'))
			);
		},
		save: function () {
			return null;
		}
	});
})(
	window.wp.blocks,
	window.wp.element,
	window.wp.blockEditor,
	window.wp.components,
	window.wp.serverSideRender,
	window.wp.i18n
);
