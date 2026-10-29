/**
 * Bind ordinary declared option controls; field types add no custom JavaScript.
 */
document.querySelectorAll('[data-field-demo]').forEach(root => {
	const form = root.querySelector('[data-field-options]');
	const state = JSON.parse(root.dataset.fieldSettings);
	const preview = root.querySelector('[data-field-test]');
	const update = () => {
		form.querySelectorAll('[data-setting-key]').forEach(control => {
			state[control.dataset.settingKey] = control.type === 'checkbox' ? control.checked : control.value;
		});
		root.querySelector('[data-draft-settings]').textContent = JSON.stringify(state, null, 2);
		const label = preview.querySelector('[data-preview-label-text]');
		const required = preview.querySelector('[data-preview-required]');
		const help = preview.querySelector('[data-preview-help]');
		const input = preview.querySelector('.logical-forms-field > input');
		if (label) label.textContent = typeof state.label === 'string' ? state.label : '';
		if (required) required.hidden = !state.required;
		if (help) help.textContent = typeof state.help === 'string' ? state.help : '';
		if (input) {
			input.placeholder = typeof state.placeholder === 'string' ? state.placeholder : '';
			input.required = !!state.required;
			const ids = [];
			if (help && help.textContent) ids.push(help.id);
			const error = preview.querySelector('.logical-forms-field-error');
			if (error) ids.push(error.id);
			if (ids.length) input.setAttribute('aria-describedby', ids.join(' '));
			else input.removeAttribute('aria-describedby');
		}
	};
	form.addEventListener('input', update);
	form.addEventListener('change', update);
	update();
});
