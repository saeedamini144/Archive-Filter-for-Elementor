/**
 * Archive Filter for Elementor — frontend behaviour.
 *
 * The widget keeps the product cards exactly as the theme / Elementor loop
 * renders them and only decides which of them are visible, so it works with
 * Loop Grid, Loop Carousel, WooCommerce shortcodes and any other card markup.
 */
(function () {
	'use strict';

	var doc = document;

	/**
	 * Parse a JSON attribute.
	 *
	 * @param {string} value Raw attribute value.
	 * @return {Object}
	 */
	function parseJSON(value) {
		if (!value) {
			return {};
		}

		try {
			return JSON.parse(value);
		} catch (error) {
			return {};
		}
	}

	/**
	 * Convert a (possibly Persian, Arabic or separated) number to a float.
	 *
	 * @param {string|number} value Raw value.
	 * @return {number|null}
	 */
	function toNumber(value) {
		var str = String(value === null || typeof value === 'undefined' ? '' : value)
			.replace(/[\u06F0-\u06F9]/g, function (digit) {
				return String('۰۱۲۳۴۵۶۷۸۹'.indexOf(digit));
			})
			.replace(/[\u0660-\u0669]/g, function (digit) {
				return String('٠١٢٣٤٥٦٧٨٩'.indexOf(digit));
			})
			.replace(/\u066B/g, '.')
			.replace(/[^\d.\-]/g, '');

		if (str === '' || str === '.' || str === '-') {
			return null;
		}

		var num = parseFloat(str);

		return isNaN(num) ? null : num;
	}

	/**
	 * Format a number for display. Only locales toNumber() can read back are
	 * used, because the price inputs are parsed again on submit.
	 *
	 * @param {number} value Number.
	 * @return {string}
	 */
	function formatNumber(value) {
		var locale = /^fa\b/i.test(doc.documentElement.lang || 'fa') ? 'fa-IR' : 'en-US';

		return (Number(value) || 0).toLocaleString(locale, {maximumFractionDigits: 8});
	}

	/**
	 * Whether the page is rendered inside the Elementor editor preview.
	 *
	 * @return {boolean}
	 */
	function isEditMode() {
		var front = window.elementorFrontend;

		if (front && typeof front.isEditMode === 'function') {
			try {
				return !!front.isEditMode();
			} catch (error) {
				/* fall through to the body class */
			}
		}

		return !!(doc.body && doc.body.classList.contains('elementor-editor-active'));
	}

	/**
	 * Read the product ID from an item wrapper.
	 *
	 * @param {Element} el Wrapper.
	 * @return {string|null}
	 */
	function itemId(el) {
		if (!el || !el.getAttribute) {
			return null;
		}

		var value = el.getAttribute('data-product-id') || el.getAttribute('data-product_id') || el.getAttribute('data-post-id');

		if (value) {
			return String(value);
		}

		var className = typeof el.className === 'string' ? el.className : '';
		var match = /\bpost-(\d+)\b/.exec(className) || /\bproduct-(\d+)\b/.exec(className);

		return match ? match[1] : null;
	}

	/**
	 * One filter instance.
	 *
	 * @param {Element} root Widget root element.
	 */
	function Filter(root) {
		this.root = root;
		this.cfg = parseJSON(root.getAttribute('data-settings'));
		this.mode = this.cfg.mode === 'inline' ? 'inline' : 'panel';
		this.target = null;
		this.items = [];
		this.empty = null;
		this.timer = null;
		this.rangeMin = null;
		this.rangeMax = null;
		this.inputMin = null;
		this.inputMax = null;
		this.fill = null;
		this.priceWrap = null;
		this.priceMin = 0;
		this.priceMax = 0;
		this.requestId = 0;
		this.requestController = null;
		this.error = null;
		this.state = {
			cat: '',
			cats: [],
			attrs: {},
			stock: '',
			min: null,
			max: null,
			onSale: false,
			featured: false,
			sort: ''
		};
	}

	/**
	 * Boot the instance.
	 */
	Filter.prototype.init = function () {
		this.root.afeFilter = this;
		this.root.setAttribute('data-afe-init', '1');

		this.sortInput = this.root.querySelector('.afe__sort-input');

		if (this.sortInput) {
			this.state.sort = this.sortInput.value;
		}

		this.initPrice();
		this.target = this.findTarget();

		if (this.target) {
			this.items = this.collectItems(this.target);
			this.empty = this.ensureEmpty();
		}

		this.bind();
		this.updateResults(this.items.length, this.items.length);
	};

	/**
	 * Locate the container holding the product cards.
	 *
	 * @return {Element|null}
	 */
	Filter.prototype.findTarget = function () {
		var selector = typeof this.cfg.target === 'string' ? this.cfg.target.trim() : '';

		this.targetIssue = '';

		if (selector) {
			var custom = null;

			try {
				custom = doc.querySelector(selector);
				this.targetIssue = custom ? '' : 'missing';
			} catch (error) {
				this.targetIssue = 'invalid';
			}

			if (custom) {
				return custom;
			}
		}

		var auto = this.autoTarget();

		if (!auto && !this.targetIssue) {
			this.targetIssue = 'none';
		}

		this.reportTarget(selector, auto);

		return auto;
	};

	/**
	 * Tell the site builder why the target could not be used: a console
	 * warning everywhere, and a visible notice inside the Elementor editor.
	 *
	 * @param {string}       selector Custom selector from the widget settings.
	 * @param {Element|null} fallback Loop found by auto-detection, if any.
	 */
	Filter.prototype.reportTarget = function (selector, fallback) {
		var old = this.root.querySelector('.afe__editor-notice');

		if (old) {
			old.parentNode.removeChild(old);
		}

		if (!this.targetIssue) {
			return;
		}

		var labels = this.cfg.labels || {};
		var key = this.targetIssue === 'none' ? 'targetNone' :
			(fallback ? 'targetFallback' : 'targetMissing');
		var fill = function (template) {
			return String(template || '').replace(/\{selector\}/g, function () {
				return selector;
			});
		};
		var text = fill(labels[key]);

		if (this.targetIssue === 'invalid' && labels.targetInvalid) {
			text = fill(labels.targetInvalid) + ' ' + text;
		}

		if (window.console && typeof window.console.warn === 'function') {
			window.console.warn('[Archive Filter for Elementor] ' + (text || 'Product loop not found: ' + selector), this.root);
		}

		if (!text || !isEditMode()) {
			return;
		}

		var notice = doc.createElement('div');
		notice.className = 'afe__editor-notice';
		notice.setAttribute('role', 'alert');
		notice.textContent = text;
		this.root.insertBefore(notice, this.root.firstChild);
	};

	/**
	 * Find the nearest product loop without a custom selector.
	 *
	 * @return {Element|null}
	 */
	Filter.prototype.autoTarget = function () {
		var selectors = ['.elementor-loop-container', 'ul.products', '.products', '.elementor-widget-woocommerce-products'];
		var section = this.root.closest('.elementor-section, .e-con, .elementor-top-section, .elementor-container');
		var pools = [];

		if (section) {
			pools.push(section);
		}

		pools.push(doc);

		for (var p = 0; p < pools.length; p += 1) {
			var candidates = [];

			for (var i = 0; i < selectors.length; i += 1) {
				candidates = candidates.concat(Array.prototype.slice.call(pools[p].querySelectorAll(selectors[i])));
			}

			candidates = candidates.filter(function (el) {
				if (el === this.root || el.contains(this.root) || this.root.contains(el)) {
					return false;
				}

				return el.hasAttribute('data-afe-context') || !!el.querySelector('[data-afe-context]') || itemId(el.querySelector('[data-product-id], li.product, .product, .elementor-post') || el) !== null;
			}, this);

			if (!candidates.length) {
				continue;
			}

			var after = candidates.filter(function (el) {
				return (this.root.compareDocumentPosition(el) & 4) === 4;
			}, this);

			return after.length ? after[0] : candidates[0];
		}

		return null;
	};

	/**
	 * Collect the outermost product wrappers inside the target.
	 *
	 * @param {Element} container Target.
	 * @return {Array}
	 */
	Filter.prototype.collectItems = function (container) {
		var found = [];

		var walk = function (node) {
			var children = node.children || [];

			for (var i = 0; i < children.length; i += 1) {
				var el = children[i];
				var id = itemId(el);

				if (id) {
					found.push({ el: el, id: id });
					continue;
				}

				if (el.children.length && el.querySelector('[data-product-id], li.product, .product, .elementor-post')) {
					walk(el);
				}
			}
		};

		walk(container);

		if (!found.length) {
			Array.prototype.forEach.call(
				container.querySelectorAll('[data-product-id], li.product, .product, .elementor-post'),
				function (el) {
					var id = itemId(el);

					if (id) {
						found.push({ el: el, id: id });
					}
				}
			);
		}

		return found;
	};

	/**
	 * Create the "no results" placeholder.
	 *
	 * @return {Element}
	 */
	Filter.prototype.ensureEmpty = function () {
		var el = doc.createElement('div');

		el.className = 'afe-empty';
		el.textContent = this.cfg.emptyText || '';

		if (this.target.parentNode) {
			this.target.parentNode.insertBefore(el, this.target.nextSibling);
		}

		return el;
	};

	/**
	 * Price slider wiring.
	 */
	Filter.prototype.initPrice = function () {
		var wrap = this.root.querySelector('[data-afe-price]');

		if (!wrap) {
			return;
		}

		this.priceWrap = wrap;
		var cfgPrice = (this.cfg && this.cfg.price) ? this.cfg.price : {};
		this.priceMin = parseFloat(wrap.getAttribute('data-min'));
		if (isNaN(this.priceMin)) {
			this.priceMin = (typeof cfgPrice.min !== 'undefined' && cfgPrice.min !== null) ? parseFloat(cfgPrice.min) : 0;
		}

		this.priceMax = parseFloat(wrap.getAttribute('data-max'));
		if (isNaN(this.priceMax) || this.priceMax <= this.priceMin) {
			this.priceMax = (typeof cfgPrice.max !== 'undefined' && cfgPrice.max !== null) ? parseFloat(cfgPrice.max) : this.priceMin;
		}

		if (this.priceMax <= this.priceMin) {
			this.priceMax = this.priceMin + 1;
		}


		this.rangeMin = wrap.querySelector('.afe__range--min');
		this.rangeMax = wrap.querySelector('.afe__range--max');
		this.inputMin = wrap.querySelector('.afe__input--min');
		this.inputMax = wrap.querySelector('.afe__input--max');
		this.fill = wrap.querySelector('.afe__range-fill');

		if (!this.rangeMin || !this.rangeMax) {
			return;
		}

		this.state.min = this.priceMin;
		this.state.max = this.priceMax;
		this.inputMin.value = formatNumber(this.priceMin);
		this.inputMax.value = formatNumber(this.priceMax);

		this.paintRange();
	};

	/**
	 * Paint the selected part of the slider.
	 */
	Filter.prototype.paintRange = function () {
		if (!this.fill || !this.priceWrap) {
			return;
		}

		var span = this.priceMax - this.priceMin || 1;
		var start = ((this.state.min - this.priceMin) / span) * 100;
		var end = ((this.state.max - this.priceMin) / span) * 100;

		start = Math.max(0, Math.min(100, start));
		end = Math.max(0, Math.min(100, end));

		var rtl = window.getComputedStyle(this.priceWrap).direction === 'rtl';

		this.fill.style.width = Math.max(0, end - start) + '%';
		this.fill.style.left = rtl ? 'auto' : start + '%';
		this.fill.style.right = rtl ? start + '%' : 'auto';
	};

	/**
	 * Bind all events.
	 */
	Filter.prototype.bind = function () {
		var self = this;

		this.root.addEventListener('click', function (event) {
			var el = event.target;

			if (!el || !el.closest) {
				return;
			}

			var tab = el.closest('.afe__cat');

			if (tab) {
				// Category items are real links: let modified clicks open the category page.
				if (tab.tagName === 'A') {
					if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
						return;
					}
					event.preventDefault();
				}
				self.selectCategory(tab);

				return;
			}

			if (el.closest('.afe__toggle')) {
				self.togglePanel();

				return;
			}

			var chip = el.closest('.afe__chip[data-afe-stock]');

			if (chip) {
				self.selectStock(chip);

				return;
			}

			if (el.closest('.afe__btn-apply')) {
				self.submit(true);

				return;
			}

			if (el.closest('.afe__btn-reset')) {
				self.reset();
			}
		});

		this.root.addEventListener('change', function (event) {
			var input = event.target;

			if (!input) {
				return;
			}

			if (input.classList.contains('afe__sort-input')) {
				self.state.sort = input.value;
				self.submit(false);

				return;
			}

			if (input.hasAttribute && (input.hasAttribute('data-afe-attr') || input.hasAttribute('data-afe-cat-filter'))) {
				self.syncSelection();
				self.autoSubmit();

				return;
			}

			var toggle = input.getAttribute ? input.getAttribute('data-afe-toggle') : null;

			if (toggle === 'on_sale') {
				self.state.onSale = input.checked;
				self.autoSubmit();
			} else if (toggle === 'featured') {
				self.state.featured = input.checked;
				self.autoSubmit();
			}
		});

		if (this.rangeMin) {
			this.rangeMin.addEventListener('input', function () {
				self.onRange('min');
			});

			this.rangeMax.addEventListener('input', function () {
				self.onRange('max');
			});

			this.inputMin.addEventListener('input', function () {
				self.onPriceField();
			});

			this.inputMax.addEventListener('input', function () {
				self.onPriceField();
			});

			this.inputMin.addEventListener('blur', function () {
				self.commitPrice();
			});

			this.inputMax.addEventListener('blur', function () {
				self.commitPrice();
			});

			[this.inputMin, this.inputMax].forEach(function (input) {
				input.addEventListener('keydown', function (event) {
					if (event.key === 'Enter') {
						event.preventDefault();
						self.commitPrice();
						self.submit(true);
					}
				});
			});
		}
	};

	/**
	 * Category tab click.
	 *
	 * @param {Element} tab Clicked tab.
	 */
	Filter.prototype.selectCategory = function (tab) {
		var tabs = this.root.querySelectorAll('.afe__cat');

		Array.prototype.forEach.call(tabs, function (item) {
			var active = item === tab;
			item.classList.toggle('is-active', active);
			item.setAttribute('aria-current', active ? 'true' : 'false');
		});

		this.state.cat = tab.getAttribute('data-afe-cat') || '';
		this.submit(false);
	};

	/**
	 * Stock chip click.
	 *
	 * @param {Element} chip Clicked chip.
	 */
	Filter.prototype.selectStock = function (chip) {
		var chips = this.root.querySelectorAll('.afe__chip[data-afe-stock]');

		Array.prototype.forEach.call(chips, function (item) {
			item.classList.toggle('is-active', item === chip);
		});

		this.state.stock = chip.getAttribute('data-afe-stock') || '';
		this.autoSubmit();
	};

	/**
	 * Read checkboxes into state.
	 */
	Filter.prototype.syncSelection = function () {
		var attrs = {};
		var cats = [];

		Array.prototype.forEach.call(this.root.querySelectorAll('input[data-afe-attr]'), function (input) {
			if (!input.checked) {
				return;
			}

			var taxonomy = input.getAttribute('data-afe-attr');

			if (!attrs[taxonomy]) {
				attrs[taxonomy] = [];
			}

			attrs[taxonomy].push(input.value);
		});

		Array.prototype.forEach.call(this.root.querySelectorAll('input[data-afe-cat-filter]'), function (input) {
			if (input.checked) {
				cats.push(input.value);
			}
		});

		this.state.attrs = attrs;
		this.state.cats = cats;
	};

	/**
	 * Slider moved.
	 *
	 * @param {string} which "min" or "max".
	 */
	Filter.prototype.onRange = function (which) {
		// Read only the dragged thumb: the browser snaps the other one to the step.
		var min = which === 'min' ? parseFloat(this.rangeMin.value) : this.state.min;
		var max = which === 'max' ? parseFloat(this.rangeMax.value) : this.state.max;
		var step = parseFloat(this.rangeMax.step) || 1;

		// The last step may end below the real maximum.
		if (which === 'max' && max + step > this.priceMax + step / 1000) {
			max = this.priceMax;
		}

		if (which === 'min' && min > max) {
			min = max;
			this.rangeMin.value = min;
		}

		if (which === 'max' && max < min) {
			max = min;
			this.rangeMax.value = max;
		}

		this.state.min = min;
		this.state.max = max;

		this.inputMin.value = formatNumber(min);
		this.inputMax.value = formatNumber(max);

		this.paintRange();
		this.autoSubmit();
	};

	/**
	 * Price typed in the two inputs.
	 */
	Filter.prototype.onPriceField = function () {
		var min = toNumber(this.inputMin.value);
		var max = toNumber(this.inputMax.value);

		if (min === null) {
			min = this.priceMin;
		}

		if (max === null) {
			max = this.priceMax;
		}

		this.state.min = Math.max(this.priceMin, Math.min(min, this.priceMax));
		this.state.max = Math.max(this.priceMin, Math.min(max, this.priceMax));

		this.rangeMin.value = this.state.min;
		this.rangeMax.value = this.state.max;

		this.paintRange();
		this.autoSubmit();
	};

	/**
	 * Normalise the typed prices on blur.
	 */
	Filter.prototype.commitPrice = function () {
		if (!this.rangeMin) {
			return;
		}

		var min = toNumber(this.inputMin.value);
		var max = toNumber(this.inputMax.value);

		if (min === null) {
			min = this.priceMin;
		}

		if (max === null) {
			max = this.priceMax;
		}

		min = Math.max(this.priceMin, Math.min(min, this.priceMax));
		max = Math.max(this.priceMin, Math.min(max, this.priceMax));

		if (min > max) {
			var swap = min;
			min = max;
			max = swap;
		}

		this.state.min = min;
		this.state.max = max;

		this.rangeMin.value = min;
		this.rangeMax.value = max;
		this.inputMin.value = formatNumber(min);
		this.inputMax.value = formatNumber(max);

		this.paintRange();
	};

	/**
	 * Open / close the dropdown panel.
	 */
	Filter.prototype.togglePanel = function () {
		if (this.mode === 'inline') {
			return;
		}

		var collapsed = this.root.classList.toggle('is-collapsed');
		var toggle = this.root.querySelector('.afe__toggle');

		if (toggle) {
			toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
		}
	};

	/**
	 * Close the dropdown panel.
	 */
	Filter.prototype.closePanel = function () {
		if (this.mode === 'inline') {
			return;
		}

		this.root.classList.add('is-collapsed');

		var toggle = this.root.querySelector('.afe__toggle');

		if (toggle) {
			toggle.setAttribute('aria-expanded', 'false');
		}
	};

	/**
	 * Submit right away when "apply automatically" is on.
	 */
	Filter.prototype.autoSubmit = function () {
		if (!this.cfg.autoApply) {
			return;
		}

		var self = this;

		if (this.timer) {
			window.clearTimeout(this.timer);
		}

		this.timer = window.setTimeout(function () {
			self.timer = null;
			self.submit(false);
		}, 250);
	};

	/**
	 * Clear every filter.
	 */
	Filter.prototype.reset = function () {
		Array.prototype.forEach.call(this.root.querySelectorAll('input[type="checkbox"]'), function (input) {
			input.checked = false;
		});

		Array.prototype.forEach.call(this.root.querySelectorAll('.afe__chip[data-afe-stock]'), function (chip, index) {
			chip.classList.toggle('is-active', index === 0);
		});

		this.state.cat = '';
		this.state.cats = [];
		this.state.attrs = {};
		this.state.stock = '';

		// Reset the active category tab to "all".
		Array.prototype.forEach.call(this.root.querySelectorAll('.afe__cat'), function (tab, index) {
			var active = index === 0;
			tab.classList.toggle('is-active', active);
			tab.setAttribute('aria-current', active ? 'true' : 'false');
		});
		this.state.onSale = false;
		this.state.featured = false;

		if (this.rangeMin) {
			this.state.min = this.priceMin;
			this.state.max = this.priceMax;
			this.rangeMin.value = this.priceMin;
			this.rangeMax.value = this.priceMax;
			this.inputMin.value = formatNumber(this.priceMin);
			this.inputMax.value = formatNumber(this.priceMax);
			this.paintRange();
		}

		this.submit(false);
	};

	/**
	 * Identify the same loop in another page, rather than taking its first loop.
	 */
	Filter.prototype.pageTarget = function (pageDoc) {
		if (this.cfg.target) {
			return pageDoc.querySelector(this.cfg.target);
		}

		var widget = this.target.closest('.elementor-widget[data-id]');
		var selector = this.target.matches('.elementor-loop-container') ? '.elementor-loop-container' :
			(this.target.matches('.products') ? '.products' : '.elementor-widget-woocommerce-products');
		var originalScope = doc;
		var pageScope = pageDoc;

		if (widget) {
			var id = widget.getAttribute('data-id');
			if (!/^[a-zA-Z0-9_-]+$/.test(id)) {
				return null;
			}
			originalScope = widget;
			pageScope = pageDoc.querySelector('.elementor-widget[data-id="' + id + '"]');
		} else if (this.target.id) {
			return pageDoc.getElementById(this.target.id);
		}

		if (!pageScope) {
			return null;
		}

		var index = Array.prototype.indexOf.call(originalScope.querySelectorAll(selector), this.target);
		return index < 0 ? null : pageScope.querySelectorAll(selector)[index] || null;
	};

	/**
	 * Find pagination belonging to this loop. Never borrow another loop's links.
	 */
	Filter.prototype.paginationScope = function (container) {
		var widget = container.closest('.elementor-widget');
		if (widget) {
			return widget;
		}

		var parent = container;
		while (parent) {
			var otherLoops = Array.prototype.some.call(parent.querySelectorAll('.elementor-loop-container, .products'), function (loop) {
				return loop !== container && !container.contains(loop) && !loop.contains(container);
			});
			if (otherLoops) {
				return null;
			}
			if (parent.querySelector('.woocommerce-pagination, .elementor-pagination, .e-load-more-anchor, .page-numbers')) {
				return parent;
			}
			parent = parent.parentElement;
		}
		return null;
	};

	/**
	 * Follow this loop's pagination recursively. Cache only a complete traversal;
	 * failed requests can be retried without losing the cards already fetched.
	 *
	 * @return {Promise}
	 */
	Filter.prototype.loadAllPages = function () {
		if (this._allPagesPromise) {
			return this._allPagesPromise;
		}

		var self = this;

		var seen = Object.create(null);
		var urls = [];
		var knownIds = Object.create(null);
		var fingerprints = Object.create(null);
		this.items.forEach(function (item) { knownIds[item.id] = true; });
		if (typeof this._initialSignature === 'undefined') {
			this._initialSignature = this.items.map(function (item) { return item.id; }).sort().join(',');
		}
		fingerprints[this._initialSignature] = true;

		function addUrl(href, base) {
			if (!href) {
				return;
			}

			var url;

			try {
				url = new URL(href, base);
			} catch (error) {
				return;
			}

			if (url.origin !== window.location.origin || !/^https?:$/.test(url.protocol)) {
				return;
			}
			url.hash = '';
			url.searchParams.sort();
			var absolute = url.href;
			if (seen[absolute]) {
				return;
			}

			seen[absolute] = true;
			urls.push(absolute);
		}

		function discover(container, base) {
			var scope = self.paginationScope(container);
			if (!scope) {
				return;
			}
			Array.prototype.forEach.call(scope.querySelectorAll('.woocommerce-pagination a[href], .elementor-pagination a[href], a.page-numbers[href], .page-numbers a[href]'), function (link) {
				addUrl(link.getAttribute('href'), base);
			});
			Array.prototype.forEach.call(scope.querySelectorAll('.e-load-more-anchor[data-next-page]'), function (anchor) {
				var page = parseInt(anchor.getAttribute('data-page'), 10);
				var max = parseInt(anchor.getAttribute('data-max-page'), 10);
				var href = anchor.getAttribute('data-next-page');
				if (page < max) {
					addUrl(href, base);
				}
				// Load-more pagination has no previous link when starting after page 1.
				if (page > 1 && href) {
					var first;
					try {
						first = new URL(href, base);
					} catch (error) {
						return;
					}
					var queryPage = false;
					var current = new URL(base);
					first.searchParams.forEach(function (value, key) {
						if (/^(e-page-[\w-]+|paged|page|product-page)$/.test(key) && parseInt(value, 10) === page + 1 && value !== current.searchParams.get(key)) {
							first.searchParams.set(key, '1');
							queryPage = true;
						}
					});
					if (!queryPage) {
						first.pathname = first.pathname.replace(/\/page\/\d+\/?$/, '/');
					}
					addUrl(first.href, base);
				}
			});
		}

		// Mark the current page visited, including query-string normalization.
		addUrl(window.location.href, window.location.href);
		urls.length = 0;
		if (this.target) {
			discover(this.target, window.location.href);
		}

		// Compatibility mode downloads whole archive pages: cap it so a large catalog cannot trigger dozens of requests.
		var limit = Math.max(1, parseInt(this.cfg.legacyPageLimit, 10) || 20);
		var fetched = 0;

		function next() {
			if (!urls.length) {
				return Promise.resolve();
			}
			if (fetched >= limit) {
				self.pagesTruncated = true;
				if (window.console && console.warn) {
					console.warn('Archive Filter for Elementor: compatibility mode stopped after ' + limit + ' extra pages. Use a Loop Grid or WooCommerce products loop for full server-side filtering.');
				}
				return Promise.resolve();
			}
			fetched += 1;
			var url = urls.shift();
			return window.fetch(url, { credentials: 'same-origin' })
				.then(function (response) {
					if (!response.ok || (response.url && new URL(response.url).origin !== window.location.origin)) {
						throw new Error('Archive page request failed');
					}
					return response.text();
				})
				.then(function (html) {
					var pageDoc = new DOMParser().parseFromString(html, 'text/html');
					var container = self.pageTarget(pageDoc);
					if (!container) {
						throw new Error('The requested loop is missing');
					}
					var found = self.collectItems(container);
					var signature = found.map(function (item) { return item.id; }).sort().join(',');
					found.forEach(function (item) {
						if (knownIds[item.id]) {
							return;
						}
						knownIds[item.id] = true;
						var clone = doc.importNode(item.el, true);
						clone.style.display = 'none';
						// Keep the loop's original wrapper (e.g. swiper-wrapper).
						var parent = self.items.length ? self.items[0].el.parentNode : self.target;
						parent.appendChild(clone);
						self.items.push({ el: clone, id: item.id });
					});
					// A repeating page must not create an unbounded pagination chain.
					if (signature && !fingerprints[signature]) {
						fingerprints[signature] = true;
						discover(container, url);
					}
					return next();
				});
		}

		this._allPagesPromise = Promise.resolve().then(next).catch(function (error) {
			self._allPagesPromise = null;
			throw error;
		});

		return this._allPagesPromise;
	};

	Filter.prototype.showError = function (message) {
		if (!this.error) {
			this.error = doc.createElement('p');
			this.error.className = 'afe__error';
			this.error.setAttribute('role', 'alert');
			this.root.appendChild(this.error);
		}
		this.error.textContent = message;
		this.error.hidden = false;
	};

	/**
	 * Apply only the latest submitted state, even if responses arrive out of order.
	 */
	Filter.prototype.submit = function (closePanel) {
		if (!this.target) {
			return;
		}

		if (this.timer) {
			window.clearTimeout(this.timer);
			this.timer = null;
		}

		var self = this;
		var requestId = ++this.requestId;
		var loaded = false;
		if (this.requestController) {
			this.requestController.abort();
		}
		this.requestController = window.AbortController ? new window.AbortController() : null;
		var controller = this.requestController;
		this.root.classList.add('is-loading');
		if (this.error) {
			this.error.hidden = true;
		}

		// Make sure every page of the archive is present in the DOM before
		// filtering, so the filter applies to ALL results (not just the page
		// that happened to be rendered first). The promise is cached.
		var ready = this.loadAllPages();

		return ready.then(function () {
			if (requestId !== self.requestId) {
				return;
			}
			loaded = true;
			var body = new URLSearchParams();
			var settings = window.AFE_DATA || {};

			body.append('action', 'afe_filter_products');
			body.append('category', self.state.cat || '');
			body.append('category_taxonomy', self.cfg.categoryTaxonomy || 'product_cat');
			body.append('scope_ids', JSON.stringify(self.items.map(function (item) { return item.id; })));
			body.append('categories', JSON.stringify(self.state.cats));
			body.append('attributes', JSON.stringify(self.state.attrs));
			body.append('taxonomies', JSON.stringify(self.cfg.taxonomies || []));
			body.append('min_price', self.state.min === null ? '' : self.state.min);
			body.append('max_price', self.state.max === null ? '' : self.state.max);
			body.append('stock', self.state.stock || '');
			body.append('on_sale', self.state.onSale ? '1' : '');
			body.append('featured', self.state.featured ? '1' : '');
			body.append('orderby', self.state.sort || '');

			return window.fetch(self.cfg.ajax || settings.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: body.toString(),
				signal: controller ? controller.signal : undefined
			})
				.then(function (response) {
					if (!response.ok) {
						throw new Error('Filter request failed');
					}
					return response.json();
				})
				.then(function (payload) {
					if (requestId !== self.requestId) {
						return;
					}

					if (!payload || !payload.success || !payload.data) {
						throw new Error('Invalid filter response');
					}

					self.applyResult(payload.data);

					if (closePanel && self.mode === 'panel' && self.cfg.closeOnApply) {
						self.closePanel();
					}
				});
		}).catch(function () {
			if (requestId === self.requestId) {
				self.showError((loaded ? self.cfg.requestErrorText : self.cfg.loadErrorText) || 'Unable to load products. Please try again.');
			}
		}).then(function () {
			if (requestId === self.requestId) {
				self.root.classList.remove('is-loading');
				self.requestController = null;
			}
		});
	};

	/**
	 * Show the matching cards, hide the rest.
	 *
	 * @param {Object} data Server payload.
	 */
	Filter.prototype.applyResult = function (data) {
		var ids = (data.ids || []).map(String);
		var order = {};
		var shown = 0;
		var visible = [];

		ids.forEach(function (id, index) {
			order[id] = index;
		});

		this.items.forEach(function (item) {
			var match = Object.prototype.hasOwnProperty.call(order, item.id);

			item.el.style.display = match ? '' : 'none';

			if (match) {
				shown += 1;
				visible.push(item);
			}
		});

		if (visible.length > 1) {
			var parent = visible[0].el.parentNode;
			var sameParent = visible.every(function (item) {
				return item.el.parentNode === parent;
			});

			if (sameParent) {
				visible.sort(function (a, b) {
					return order[a.id] - order[b.id];
				});

				visible.forEach(function (item) {
					parent.appendChild(item.el);
				});
			}
		}

		if (this.empty) {
			// With a capped download, matches may sit on pages that were not fetched.
			var elsewhere = shown === 0 && ((data.total || 0) > 0 || !!this.pagesTruncated);

			this.empty.textContent = elsewhere && this.cfg.elsewhereText ? this.cfg.elsewhereText : (this.cfg.emptyText || '');
			this.empty.classList.toggle('is-visible', shown === 0);
		}

		this.target.classList.toggle('afe-target--empty', shown === 0);

		// All cards are now on this page; native pagination would reset the filter.
		var pagination = this.paginationScope(this.target);
		if (pagination) {
			Array.prototype.forEach.call(pagination.querySelectorAll('.woocommerce-pagination, .elementor-pagination, .e-load-more-anchor, .e-load-more-anchor ~ .elementor-button-wrapper, .e-load-more-message'), function (node) {
				node.hidden = true;
			});
		}

		this.updateCounts(data.counts || {});
		this.updateResults(shown, data.total || ids.length);
		this.fireUpdate();
	};

	/**
	 * Refresh the live term counters.
	 *
	 * @param {Object} counts taxonomy => { termId: count }.
	 */
	Filter.prototype.updateCounts = function (counts) {
		Array.prototype.forEach.call(this.root.querySelectorAll('.afe__term-count[data-tax][data-term]'), function (node) {
			var map = counts[node.getAttribute('data-tax')] || {};
			var termId = node.getAttribute('data-term');
			var value = Object.prototype.hasOwnProperty.call(map, termId) ? parseInt(map[termId], 10) || 0 : 0;
			node.textContent = formatNumber(value);
			node.classList.toggle('is-zero', value === 0);
		});
	};

	/**
	 * Update the "showing x of y" line.
	 *
	 * @param {number} shown Visible cards.
	 * @param {number} total Matched products.
	 */
	Filter.prototype.updateResults = function (shown, total) {
		var el = this.root.querySelector('.afe__count');

		if (!el) {
			return;
		}

		var template = this.cfg.resultsTemplate || '';

		if (!template) {
			return;
		}

		var categories = parseInt(this.cfg.categories, 10);

		if (isNaN(categories)) {
			categories = this.root.querySelectorAll('.afe__cat').length - 1;
		}

		categories = Math.max(0, categories);

		el.innerHTML = template
			.replace(/\{shown\}/g, '<b>' + formatNumber(shown) + '</b>')
			.replace(/\{total\}/g, '<b>' + formatNumber(total) + '</b>')
			.replace(/\{categories\}/g, '<b>' + formatNumber(categories) + '</b>');
	};

	/**
	 * Let Elementor / carousels know the layout changed.
	 */
	Filter.prototype.fireUpdate = function () {
		try {
			window.dispatchEvent(new Event('resize'));
		} catch (error) {
			/* older browsers */
		}

		var swiperEl = this.target.closest ? this.target.closest('.swiper') : null;

		if (swiperEl && swiperEl.swiper && typeof swiperEl.swiper.update === 'function') {
			swiperEl.swiper.update();
		}

		var detail = { root: this.root, target: this.target };
		var event;

		try {
			event = new CustomEvent('afe:filtered', { detail: detail });
		} catch (error) {
			event = doc.createEvent('CustomEvent');
			event.initCustomEvent('afe:filtered', true, true, detail);
		}

		doc.dispatchEvent(event);
	};

	/**
	 * Initialise every not-yet-initialised widget inside a scope.
	 *
	 * @param {Element|Document} scope Scope.
	 */
	function boot(scope) {
		var roots = (scope || doc).querySelectorAll('.afe[data-settings]:not([data-afe-init])');

		Array.prototype.forEach.call(roots, function (root) {
			var instance = new Filter(root);
			instance.init();
		});
	}

	/**
	 * Register the Elementor editor hook once the frontend is ready.
	 */
	function hookElementor() {
		if (!window.elementorFrontend || !window.elementorFrontend.hooks || window.elementorFrontend.__afeHooked) {
			return;
		}

		window.elementorFrontend.__afeHooked = true;

		window.elementorFrontend.hooks.addAction('frontend/element_ready/afe_archive_filter.default', function ($scope) {
			boot($scope && $scope[0] ? $scope[0] : doc);
		});
	}

	if (doc.readyState === 'loading') {
		doc.addEventListener('DOMContentLoaded', function () {
			boot();
		});
	} else {
		boot();
	}

	window.addEventListener('elementor/frontend/init', hookElementor);
	doc.addEventListener('elementor/frontend/init', hookElementor);
	hookElementor();

	window.setTimeout(hookElementor, 500);

	window.AFEFilter = { boot: boot, Filter: Filter, formatNumber: formatNumber, toNumber: toNumber };
})();
