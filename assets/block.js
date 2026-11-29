(function (wp) {
	'use strict';
	var el = wp.element.createElement;
	var TextControl = wp.components.TextControl;
	var PanelBody = wp.components.PanelBody;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var ServerSideRender = wp.serverSideRender;

	wp.blocks.registerBlockType('nice-rank/form', {
		edit: function (props) {
			var a = props.attributes;
			var set = function (key) {
				return function (value) {
					var next = {};
					next[key] = value;
					props.setAttributes(next);
				};
			};
			return el(
				'div',
				useBlockProps(),
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: 'Form' },
						el(TextControl, { label: 'Heading', value: a.title, onChange: set('title') }),
						el(TextControl, { label: 'Button text', value: a.button, onChange: set('button'), placeholder: 'Send' }),
						el(TextControl, {
							label: 'Marketing opt-in wording',
							help: 'Shown with a tick box. Leave empty for no tick box.',
							value: a.consent,
							onChange: set('consent')
						})
					)
				),
				el('div', { style: { pointerEvents: 'none' } }, el(ServerSideRender, { block: 'nice-rank/form', attributes: a }))
			);
		},
		save: function () {
			return null;
		}
	});
	wp.blocks.registerBlockType('nice-rank/business', {
		edit: function (props) {
			return el(
				'div',
				useBlockProps(),
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: 'Business details' },
						el(wp.components.SelectControl, {
							label: 'Show',
							value: props.attributes.show,
							options: [
								{ label: 'Address, hours and map', value: 'all' },
								{ label: 'Address and contact details', value: 'address' },
								{ label: 'Opening hours', value: 'hours' },
								{ label: 'Map', value: 'map' }
							],
							onChange: function (value) {
								props.setAttributes({ show: value });
							}
						})
					)
				),
				el('div', { style: { pointerEvents: 'none' } }, el(ServerSideRender, { block: 'nice-rank/business', attributes: props.attributes }))
			);
		},
		save: function () {
			return null;
		}
	});
})(window.wp);
