(() => {
	const form = document.querySelector('.quokka-setup__form');
	const status = form?.querySelector('[data-quokka-setup-status]');

	if (!status) {
		return;
	}

	const groups = form.querySelectorAll('[data-quokka-setup-parent]');
	const syncFields = () => {
		groups.forEach(group => {
			const parent = document.getElementById(group.dataset.quokkaSetupParent);

			if (parent) {
				group.disabled = !parent.checked;
			}
		});
	};

	syncFields();

	const currentValues = () => JSON.stringify(Array.from(new FormData(form)));
	const savedValues = currentValues();

	const updateStatus = () => {
		syncFields();
		status.textContent = currentValues() === savedValues ? '' : status.dataset.message;
	};

	form.addEventListener('input', updateStatus);
	form.addEventListener('change', updateStatus);
	window.addEventListener('pageshow', updateStatus);
})();

(() => {
	const select = document.querySelector('#quokka-setup-permalink-choice');
	const preview = document.querySelector('#quokka-setup-permalink-preview');

	if (select && preview) {
		const updatePreview = () => {
			preview.textContent = select.selectedOptions[0]?.dataset.quokkaSetupPreview || '';
			preview.hidden = !preview.textContent;
		};
		select.addEventListener('change', updatePreview);
		updatePreview();
	}
})();

(() => {
	document.querySelectorAll('[data-quokka-wizard-parent]').forEach(group => {
		const parent = document.getElementById(group.dataset.quokkaWizardParent);

		if (!parent) {
			return;
		}

		const sync = () => {
			const enabled = parent.value === '1'
				|| (parent.value === 'keep' && group.dataset.quokkaWizardCurrent === '1');
			group.hidden = !enabled;
			group.disabled = !enabled;
		};

		parent.addEventListener('change', sync);
		window.addEventListener('pageshow', sync);
		sync();
	});
})();
