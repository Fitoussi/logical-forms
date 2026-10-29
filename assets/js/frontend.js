/**
 * Progressive feedback for native POSTs; validation and acceptance stay on PHP.
 */
for (const form of document.querySelectorAll('form.logical-forms[data-processing-label]')) {
	const buttons = Array.from(form.querySelectorAll('button[type="submit"]'));
	const initial = buttons.map(button => ({text:button.textContent, disabled:button.disabled}));
	let busy = false;
	const reset = () => {
		busy = false;
		form.removeAttribute('aria-busy');
		buttons.forEach((button, index) => {
			button.textContent = initial[index].text;
			button.disabled = initial[index].disabled;
		});
	};
	form.addEventListener('submit', event => {
		if (busy) { event.preventDefault(); return; }
		queueMicrotask(() => {
			if (event.defaultPrevented) return;
			busy = true;
			form.setAttribute('aria-busy', 'true');
			buttons.forEach(button => {
				button.textContent = form.dataset.processingLabel;
				button.disabled = true;
			});
		});
	});
	window.addEventListener('pageshow', reset);
}
