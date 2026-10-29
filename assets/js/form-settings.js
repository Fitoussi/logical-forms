/**
 * Page-owned native save feedback and documented bubbling settings events.
 */
for (const form of document.querySelectorAll('[data-general-settings]')) {
	const strings = JSON.parse(form.dataset.strings);
	const status = form.querySelector('[data-general-save-state]');
	const button = form.querySelector('button[type="submit"]');
	const snapshot = () => JSON.stringify(Array.from(new FormData(form).entries()));
	const initial = snapshot();
	let submitting = false;
	const dirty = () => form.dataset.hasError === 'true' || snapshot() !== initial;
	const emit = (name, detail = {}, cancelable = false) => form.dispatchEvent(new CustomEvent('logicalforms:settings.' + name, {
		bubbles:true, cancelable, detail:{formId:Number(form.dataset.formId), section:'general', element:form, ...detail},
	}));
	const update = () => {
		status.textContent = dirty() ? strings.unsaved : strings.saved;
		status.dataset.state = dirty() ? 'dirty' : 'saved';
		const select = form.querySelector('[name="status"]');
		form.querySelector('#' + CSS.escape(select.id + '-help')).textContent = strings[select.value] || '';
	};
	for (const name of ['input','change']) form.addEventListener(name, event => {
		update();
		emit('change', {name:event.target.name, dirty:dirty()});
	});
	form.addEventListener('submit', event => {
		if (submitting || !emit('save.before', {}, true)) { event.preventDefault(); return; }
		queueMicrotask(() => {
			if (event.defaultPrevented) return;
			submitting = true;
			button.disabled = true;
			status.textContent = strings.saving;
			form.setAttribute('aria-busy','true');
		});
	});
	window.addEventListener('beforeunload', event => {
		if (dirty() && !submitting) { event.preventDefault(); event.returnValue = ''; }
	});
	window.addEventListener('pageshow', () => {
		submitting = false;
		button.disabled = false;
		form.removeAttribute('aria-busy');
		update();
	});
	update();
	emit('ready');
	if (form.dataset.saved === 'true') emit('saved', {version:Number(form.querySelector('[name="version"]').value)});
	if (form.dataset.hasError === 'true') emit('save.failed');
}
