/**
 * Preview form-wide appearance inside the existing read-only preview document.
 * PHP owns controls, validation and saving; edits here make no requests.
 */
const $ = window.jQuery;

$('[data-appearance-settings]').each(function () {
	const form = this;
	const $form = $(form);
	const frame = form.querySelector('[data-appearance-preview]');
	const fields = window.logicalFormsAppearance.fields;
	let root;
	let sheet;

	/**
	 * Collect optional, bounded overrides without applying incomplete color typing.
	 *
	 * @return {Object} CSS variable names and their safe preview values.
	 */
	function variables() {
		const values = {};
		$form.find('[data-appearance-key]').each(function () {
			const key = this.dataset.appearanceKey;
			const field = fields[key];
			const value = this.value;
			if (value === '' || key === 'preset' || !this.checkValidity()) {
				return;
			}
			if (key === 'control_size') {
				const sizes = {
					compact: [5, 10, 36],
					standard: [7, 12, 40],
					comfortable: [10, 14, 46],
				};
				const size = sizes[value];
				values['--logical-forms-input-padding-y'] = size[0] + 'px';
				values['--logical-forms-input-padding-x'] = size[1] + 'px';
				values['--logical-forms-input-height'] = size[2] + 'px';
			} else if (key === 'alignment') {
				values['--logical-forms-margin-start'] =
					value === 'left' ? '0' : 'auto';
				values['--logical-forms-margin-end'] =
					value === 'right' ? '0' : 'auto';
			} else {
				values['--logical-forms-' + key.replaceAll('_', '-')] =
					value + (field.min !== undefined ? 'px' : '');
			}
		});
		return values;
	}

	/**
	 * Replace only preview styles, preserving PHP-rendered fields and their values.
	 *
	 * @return {void}
	 */
	function update() {
		if (!root) {
			return;
		}
		const preset = $form.find('[data-appearance-key="preset"]').val();
		root.classList.remove(
			'logical-forms-theme-clean',
			'logical-forms-theme-soft'
		);
		root.classList.add('logical-forms-theme-' + preset);
		const declarations = Object.entries(variables())
			.map(([key, value]) => key + ':' + value + ';')
			.join('');
		sheet.textContent =
			'.logical-forms.logical-forms-form-' +
			form.dataset.formId +
			'{' +
			declarations +
			'}';
		const style = frame.contentWindow.getComputedStyle(root);
		$form.find('[data-appearance-color]').each(function () {
			const key = this.dataset.appearanceColor;
			const color = style
				.getPropertyValue('--logical-forms-' + key.replaceAll('_', '-'))
				.trim();
			if (/^#[a-f0-9]{6}$/i.test(color)) {
				this.value = color;
			}
		});
	}

	/**
	 * Initialize the isolated PHP preview; remove its saved override block so reset
	 * can return to the preset instead of revealing the previously saved override.
	 *
	 * @return {void}
	 */
	function mount() {
		const document = frame.contentDocument;
		root = document.querySelector('[data-logical-form]');
		if (!root) {
			return;
		}
		$(document)
			.find(
				'#logical-forms-frontend-inline-css, [id^="logical-forms-appearance-"]'
			)
			.remove();
		sheet = document.createElement('style');
		sheet.textContent = '';
		document.head.append(sheet);
		const chrome = document.createElement('style');
		chrome.textContent =
			'body.logical-forms-preview-page .logical-forms-preview-header{display:none}body.logical-forms-preview-page .logical-forms-preview-canvas{margin:0;max-width:none;padding:16px;border:0;background:transparent}body.logical-forms-preview-page{background:#fff}';
		document.head.append(chrome);
		frame.dataset.ready = 'true';
		update();
	}

	/**
	 * Reveal invalid controls before native validation tries to focus them.
	 * Capture is needed because the browser's invalid event does not bubble.
	 *
	 * @param {Event} event Native constraint-validation event.
	 * @return {void}
	 */
	function revealInvalidGroup(event) {
		const group = event.target.closest('.logical-forms-appearance-group');
		if (group) {
			group.open = true;
		}
	}

	form.addEventListener('invalid', revealInvalidGroup, true);
	$form.on('input change', '[data-appearance-key]', update);
	$form.on('input', '[data-appearance-color]', function () {
		$form
			.find(
				'[data-appearance-key="' + this.dataset.appearanceColor + '"]'
			)
			.val(this.value)
			.trigger('input');
	});
	$form
		.find('[data-appearance-reset]')
		.prop('hidden', false)
		.on('click', function () {
			$form
				.find('[data-appearance-key]')
				.not('[data-appearance-key="preset"]')
				.val('');
			$form.find('[data-appearance-key="preset"]').trigger('change');
		});
	$(frame).on('load', mount);
	if (frame.contentDocument?.readyState === 'complete') {
		mount();
	}
});
