/* Varukorg och kassa. Ger snabb återkoppling i formuläret; servern (class-mbp-pnr.php) avgör. */
(function ($) {
	'use strict';

	const FIRST = 'mbp_personnummer';
	const REPEAT = 'mbp_personnummer_repeat';

	/** Tolv siffror, eller null. Samma regler som MBP_PNR::normalize(). */
	function normalizePnr(value) {
		const digits = value.replace(/[\s-]+/g, '');
		if (!/^(19|20)\d{10}$/.test(digits)) return null;

		const year = Number(digits.slice(0, 4));
		const month = Number(digits.slice(4, 6));
		let day = Number(digits.slice(6, 8));
		if (day > 60) day -= 60; // samordningsnummer

		const date = new Date(year, month - 1, day);
		if (date.getFullYear() !== year || date.getMonth() !== month - 1 || date.getDate() !== day) return null;
		if (date > new Date()) return null;

		let sum = 0;
		[...digits.slice(2)].forEach((digit, i) => {
			const n = Number(digit) * (i % 2 === 0 ? 2 : 1);
			sum += n > 9 ? n - 9 : n;
		});
		return sum % 10 === 0 ? digits : null;
	}

	/** Felmeddelande för ett fält, eller tom sträng. */
	function problem(field) {
		const value = field.type === 'checkbox' ? (field.checked ? 'ja' : '') : field.value.trim();
		const digits = (s) => s.replace(/\D+/g, '');

		if (field.id === 'terms') return value ? '' : 'Du måste godkänna villkoren för att lägga beställningen.';
		if (field.id === FIRST) {
			if (!value) return 'Fyll i personnummer.';
			return normalizePnr(value) ? '' : 'Kontrollera personnumret (format ÅÅÅÅMMDD-XXXX).';
		}
		if (field.id === REPEAT) {
			if (!value) return 'Upprepa personnumret.';
			return digits(value) === digits(document.getElementById(FIRST).value) ? '' : 'Personnumren matchar inte.';
		}
		if (!value) return 'Fyll i ' + labelText(field).toLowerCase() + '.';
		if (field.type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) return 'Kontrollera e-postadressen.';
		return '';
	}

	function labelText(field) {
		const label = document.querySelector('label[for="' + field.id + '"]');
		if (!label) return 'fältet';
		const clone = label.cloneNode(true);
		clone.querySelectorAll('.required, .optional').forEach((el) => el.remove());
		return clone.textContent.trim();
	}

	/** Alla obligatoriska fält som syns, i den ordning de står. */
	function requiredFields(form) {
		const fields = [...form.querySelectorAll('.validate-required input, .validate-required select')]
			.filter((el) => el.type !== 'hidden' && el.closest('.form-row').offsetParent !== null);
		const terms = form.querySelector('#terms');
		if (terms && !fields.includes(terms)) fields.push(terms);
		return fields;
	}

	function show(field, message) {
		const row = field.closest('.form-row');
		const id = field.id + '_description';
		row.querySelectorAll('.checkout-inline-error-message').forEach((el) => el.remove());
		row.classList.toggle('woocommerce-invalid', message !== '');

		if (!message) {
			field.removeAttribute('aria-invalid');
			field.removeAttribute('aria-describedby');
			return;
		}
		const p = document.createElement('p');
		p.className = 'checkout-inline-error-message';
		p.id = id;
		p.textContent = message;
		row.append(p);
		field.setAttribute('aria-invalid', 'true');
		field.setAttribute('aria-describedby', id);
	}

	function summary(errors) {
		const box = document.getElementById('mbp-errors');
		box.replaceChildren();
		box.hidden = errors.length === 0;
		if (box.hidden) return;

		const title = document.createElement('b');
		title.textContent = 'Kontrollera följande:';
		const list = document.createElement('ul');
		errors.forEach(({ field, message }) => {
			const link = document.createElement('a');
			link.href = '#' + field.id;
			link.textContent = message;
			link.addEventListener('click', (event) => {
				event.preventDefault();
				field.focus();
			});
			const item = document.createElement('li');
			item.append(link);
			list.append(item);
		});
		box.append(title, list);
		box.focus();
		box.scrollIntoView({ block: 'center' });
	}

	function initCheckout() {
		const $form = $('form.checkout');
		if (!$form.length) return;
		const form = $form[0];

		// WooCommerce anropar denna före betaltilläggen. false stoppar beställningen.
		$form.on('checkout_place_order', () => {
			const errors = [];
			requiredFields(form).forEach((field) => {
				const message = problem(field);
				show(field, message);
				if (message) errors.push({ field, message });
			});
			summary(errors);
			return errors.length === 0;
		});

		// Visa felet när man lämnar ett ifyllt fält, ta bort det så fort det är rättat.
		$form.on('focusout', '.validate-required input', function () {
			if (this.type !== 'checkbox' && this.value.trim()) show(this, problem(this));
		});
		$form.on('input change', '.validate-required input', function () {
			if (this.getAttribute('aria-invalid') && !problem(this)) show(this, '');
		});

		// Länken "villkor" i kryssrutetexten fäller ut rutan ovanför.
		$form.on('click', 'a.woocommerce-terms-and-conditions-link', (event) => {
			const terms = document.getElementById('mbp-terms');
			if (!terms) return;
			event.preventDefault();
			event.stopPropagation();
			terms.open = true;
			terms.scrollIntoView({ block: 'start', behavior: 'smooth' });
		});

		$(document.body).on('checkout_error', () => summary([]));
	}

	function initSummaryToggle() {
		const button = document.querySelector('.mbp-co__toggle');
		if (!button) return;
		button.addEventListener('click', () => {
			const open = button.getAttribute('aria-expanded') !== 'true';
			button.setAttribute('aria-expanded', String(open));
		});
	}

	$(function () {
		initCheckout();
		initSummaryToggle();
	});
}(jQuery));
