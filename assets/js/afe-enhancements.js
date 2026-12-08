/** Paged rendering, shareable filters, accessible mobile drafts and option presentation. */
(function () {
	'use strict';
	var Filter = window.AFEFilter.Filter;
	var proto = Filter.prototype;
	var original = {};
	['init', 'submit', 'applyResult', 'updateCounts', 'autoSubmit', 'reset', 'togglePanel', 'closePanel'].forEach(function (name) { original[name] = proto[name]; });
	function copy(value) { return JSON.parse(JSON.stringify(value)); }
	function nodes(scope, selector) { return Array.from(scope.querySelectorAll(selector)); }
	function element(tag, className, text) {
		var node = document.createElement(tag);
		node.className = className || '';
		if (typeof text !== 'undefined') { node.textContent = text; }
		if (tag === 'button') { node.type = 'button'; }
		return node;
	}
	var number = window.AFEFilter.formatNumber;
	var toNumber = window.AFEFilter.toNumber;
	// Pagination rendered by the product loop itself (Elementor Loop Grid or WooCommerce).
	var PAGE_LINKS = 'a.page-numbers, .elementor-pagination a, .woocommerce-pagination a';
	var LOAD_MORE = '.e-loop__load-more .elementor-button, .e-load-more-anchor ~ .elementor-button-wrapper .elementor-button';
	var LOOP_FOOTER = '.e-load-more-spinner, .e-load-more-anchor, .e-loop__load-more, .elementor-button-wrapper, .e-load-more-message, .elementor-pagination';
	function mobile() { return window.matchMedia('(max-width: 767px)').matches; }
	function siblingsAfter(node, selector) {
		var found = [];
		for (var next = node.nextElementSibling; next; next = next.nextElementSibling) { if (next.matches(selector)) { found.push(next); } }
		return found;
	}
	proto.label = function (key) {
		return (this.cfg.labels || {})[key] || ({clear: 'Clear all filters', remove: 'Remove', price: 'Price', loading: 'Loading products…', search: 'Search options…', more: 'Show more', less: 'Show less', close: 'Close filters', apply: 'Show {count} products', removePrice: 'Remove price limit'})[key];
	};

	proto.init = function () {
		original.init.call(this);
		this.upgrade();
	};
	proto.upgrade = function () {
		if (this.enhanced) { return; }
		this.enhanced = true;
		var contextNode = this.target && (this.target.matches('[data-afe-context]') ? this.target : this.target.querySelector('[data-afe-context]'));
		this.contextToken = contextNode ? contextNode.getAttribute('data-afe-context') : '';
		// The page the product loop itself is showing (e.g. /page/3/ or ?e-page-…=3).
		this.nativePage = Math.max(1, parseInt(contextNode && contextNode.getAttribute('data-afe-page'), 10) || 1);
		this.defaults = copy(this.state);
		this.appliedState = copy(this.state);
		this.page = this.nativePage;
		this.previewId = 0;
		this.active = element('div', 'afe__active');
		this.active.setAttribute('aria-label', this.label('remove'));
		this.root.appendChild(this.active);
		var resultCount = this.root.querySelector('.afe__count');
		if (resultCount) { resultCount.setAttribute('aria-live', 'polite'); resultCount.setAttribute('aria-atomic', 'true'); }
		this.decorateOptions();
		this.installMobile();
		var self = this;
		this.root.addEventListener('click', function (event) {
			var button = event.target.closest('[data-afe-remove]');
			if (button) { self.removeFilter(JSON.parse(button.dataset.afeRemove)); }
		});
		if (this.target) {
			this.loading = element('div', 'afe__loading');
			this.loading.hidden = true;
			var status = element('p', '', this.label('loading'));
			status.setAttribute('role', 'status');
			this.loading.appendChild(status);
			var skeletons = element('div', 'afe__skeletons');
			skeletons.setAttribute('aria-hidden', 'true');
			for (var i = 0; i < 3; i++) { skeletons.appendChild(element('div', 'afe__skeleton')); }
			this.loading.appendChild(skeletons);
			this.target.before(this.loading);
			if (this.contextToken) { this.installPagination(); }
			if (this.empty) {
				this.empty.setAttribute('role', 'status');
				this.empty.addEventListener('click', function (event) {
					if (event.target.closest('[data-afe-clear-price]')) { self.removeFilter({type: 'price'}); }
					if (event.target.closest('[data-afe-clear-all]')) { self.reset(); }
				});
			}
		}
		if (this.cfg.saveUrl !== false) {
			this.urlKey = this.cfg.stateKey || ('afe_' + ((this.root.closest('[data-id]') || this.root).getAttribute('data-id') || 'filters'));
			window.addEventListener('popstate', function () {
				if (!self.root.isConnected) { return; }
				if (self.mobileOpen) { self.closePanel(); }
				self.readUrl();
				self.submit(false, {page: self.page, history: false});
			});
			this.readUrl();
		}
		this.renderActive();
		// Shared links are rendered with their filters; otherwise keep the loop's own page and only fetch totals.
		if (this.hasUrlState) { this.initialRequest = this.submit(false, {page: this.page, history: false}); }
		else if (this.contextToken) {
			// Fetch totals right away only when they are visible on load; otherwise wait for the visitor.
			var visibleTotal = /\{total\}/.test(this.cfg.resultsTemplate || '') && this.root.querySelector('.afe__count');
			var visibleCounts = this.mode === 'inline' && this.root.querySelector('.afe__term-count');
			if (visibleTotal || visibleCounts) { this.initialRequest = this.refreshTotals(); }
			else { this.deferTotals(); }
		}
	};
	// One request on the first sign of interest (hover, touch, keyboard focus) instead of one per page view.
	proto.deferTotals = function () {
		var self = this;
		var events = ['pointerenter', 'pointerdown', 'focusin'];
		function start() {
			events.forEach(function (name) { self.root.removeEventListener(name, start); });
			if (self.appliedTotal === undefined && !self.initialRequest) { self.initialRequest = self.refreshTotals(); }
		}
		events.forEach(function (name) { self.root.addEventListener(name, start, {passive: true}); });
	};

	proto.setBusy = function (busy) {
		this.busy = busy;
		if (this.target) {
			this.target.setAttribute('aria-busy', busy ? 'true' : 'false');
			this.target.classList.toggle('afe-products--loading', busy);
		}
		if (this.loading) { this.loading.hidden = !busy; }
		var widget = this.target && this.target.closest('.elementor-widget');
		if (widget) { widget.classList.toggle('e-load-more-pagination-loading', busy); }
	};
	// Counts and totals for the page as rendered by the loop, without touching its products.
	proto.refreshTotals = function () {
		var self = this;
		return this.request(this.body(this.state, this.page, true)).then(function (data) {
			if (self.appliedTotal !== undefined) { return; }
			self.pages = data.pages;
			self.appliedCounts = copy(data.counts || {});
			self.appliedTotal = data.total;
			self.updateCounts(data.counts || {});
			self.updateResults(self.items.length, data.total);
			self.updateApply(data.total);
			self.updateEmpty(data.total);
		}).catch(function () {});
	};

	/* ---------- The product loop's own pagination ---------- */

	proto.paginationType = function () {
		var widget = this.target.closest('.elementor-widget');
		try { return (JSON.parse(widget && widget.getAttribute('data-settings') || '{}') || {}).pagination_type || ''; } catch (_) { return ''; }
	};
	proto.loopContainer = function () {
		return this.target.matches('.elementor-loop-container') ? this.target : this.target.querySelector('.elementor-loop-container') || this.target.closest('.elementor-loop-container');
	};
	proto.installPagination = function () {
		var self = this;
		this.pagerScope = this.paginationScope(this.target) || this.target.parentElement;
		var anchor = this.pagerScope && this.pagerScope.querySelector('.e-load-more-anchor');
		this.pages = anchor ? Math.max(1, parseInt(anchor.getAttribute('data-max-page'), 10) || 1) : this.pages;
		if (!this.pagerScope) { return; }
		// Capture phase: runs before the loop's own handlers, which would load pages without the filters.
		this.pagerScope.addEventListener('click', function (event) {
			var control = event.target.closest(PAGE_LINKS + ', ' + LOAD_MORE);
			if (!control || !self.pagerScope.contains(control) || self.target.contains(control)) { return; }
			var loadMore = control.matches(LOAD_MORE);
			// Let modified clicks open the link in a new tab.
			if (!loadMore && (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey)) { return; }
			event.preventDefault();
			event.stopImmediatePropagation();
			if (self.busy) { return; }
			if (loadMore) { self.loadMore(); return; }
			var page = self.linkPage(control);
			if (page && page !== self.page) { self.goToPage(page); }
		}, true);
		if (this.paginationType() === 'load_more_infinite_scroll' && anchor) {
			// Detach Elementor's own infinite-scroll observer by swapping in an identical anchor.
			anchor.replaceWith(anchor.cloneNode(true));
			this.observeAnchor();
		}
	};
	proto.linkPage = function (link) {
		// Previous/next are relative to the page on screen.
		if (link.classList.contains('next')) { return this.page + 1; }
		if (link.classList.contains('prev')) { return Math.max(1, this.page - 1); }
		if (link.dataset.afePage) { return parseInt(link.dataset.afePage, 10); }
		var href = link.getAttribute('href') || '';
		var match = href.match(/[?&](?:paged|page|product-page|e-page-[^=&#]+)=(\d+)/) || href.match(/\/page\/(\d+)\/?(?:[?#]|$)/);
		if (match) { return parseInt(match[1], 10); }
		var text = toNumber(link.textContent);
		return text && text > 0 ? Math.round(text) : 1;
	};
	proto.goToPage = function (page) {
		var self = this;
		this.state = copy(this.appliedState);
		this.restoreControls();
		return this.submit(false, {page: page}).then(function () {
			var top = self.target.getBoundingClientRect().top;
			if (top < 0) { self.target.scrollIntoView({behavior: 'smooth', block: 'start'}); }
		});
	};
	proto.loadMore = function () {
		if (this.busy || !this.pages || this.page >= this.pages) { return; }
		this.state = copy(this.appliedState);
		this.restoreControls();
		return this.submit(false, {page: this.page + 1, append: true});
	};
	proto.observeAnchor = function () {
		if (this.anchorObserver) { this.anchorObserver.disconnect(); }
		if (!window.IntersectionObserver || this.paginationType() !== 'load_more_infinite_scroll') { return; }
		var loop = this.loopContainer();
		var anchor = loop && siblingsAfter(loop, '.e-load-more-anchor')[0];
		if (!anchor) { return; }
		var self = this;
		this.anchorObserver = new IntersectionObserver(function (entries) {
			if (entries.some(function (entry) { return entry.isIntersecting; })) { self.loadMore(); }
		});
		this.anchorObserver.observe(anchor);
	};
	// Swap the loop's pagination for the one rendered with the filtered results.
	proto.syncPagination = function (parsed, data) {
		var scope = this.pagerScope;
		if (!scope) { return; }
		if (data.renderer === 'elementor') {
			var live = this.loopContainer();
			var fresh = parsed.querySelector('.elementor-loop-container');
			if (!live || !fresh) { return; }
			siblingsAfter(live, LOOP_FOOTER).forEach(function (node) { node.remove(); });
			var after = live;
			siblingsAfter(fresh, LOOP_FOOTER).forEach(function (node) {
				var copyNode = document.importNode(node, true);
				after.after(copyNode);
				after = copyNode;
			});
			var widget = live.closest('.elementor-widget');
			if (widget) { widget.classList.toggle('e-load-more-pagination-end', data.page >= data.pages); }
		} else {
			var current = nodes(scope, '.woocommerce-pagination').filter(function (node) { return !this.target.contains(node); }, this)[0];
			var replacement = data.pagination ? new DOMParser().parseFromString(data.pagination, 'text/html').querySelector('.woocommerce-pagination') : null;
			replacement = replacement && document.importNode(replacement, true);
			if (current && replacement) { current.replaceWith(replacement); }
			else if (current) { current.remove(); }
			else if (replacement) { var list = this.target.matches('.products') ? this.target : this.target.querySelector('.products') || this.target; list.after(replacement); }
		}
		this.observeAnchor();
	};
	// Links keep working when opened in a new tab: they carry the filters and the page.
	proto.rewritePageLinks = function () {
		if (!this.pagerScope) { return; }
		var self = this;
		nodes(this.pagerScope, PAGE_LINKS).forEach(function (link) {
			if (self.target.contains(link)) { return; }
			var page = self.linkPage(link);
			link.dataset.afePage = String(page);
			if (self.urlKey) { link.setAttribute('href', self.stateUrl(self.appliedState, page)); }
		});
	};
	proto.body = function (state, page, preview) {
		var body = new URLSearchParams();
		body.set('action', 'afe_filter_products');
		body.set('context', this.contextToken);
		body.set('category_taxonomy', this.cfg.categoryTaxonomy || 'product_cat');
		body.set('category', state.cat || '');
		body.set('categories', JSON.stringify(state.cats));
		body.set('attributes', JSON.stringify(state.attrs));
		body.set('taxonomies', JSON.stringify(this.cfg.taxonomies || []));
		body.set('min_price', state.min === this.priceMin || state.min === null ? '' : state.min);
		body.set('max_price', state.max === this.priceMax || state.max === null ? '' : state.max);
		body.set('stock', state.stock || '');
		body.set('on_sale', state.onSale ? '1' : '');
		body.set('featured', state.featured ? '1' : '');
		body.set('orderby', state.sort || '');
		body.set('page', page || 1);
		if (preview) { body.set('preview', '1'); }
		return body;
	};
	proto.unwrap = function (response, payload) {
		if (!response.ok || !payload?.success || !payload.data) {
			var error = new Error(payload?.data?.message || this.cfg.requestErrorText || 'Loading products failed. Please try again.');
			error.afeUserMessage = true;
			throw error;
		}
		return payload.data;
	};
	// Cacheable GET on the REST route; admin-ajax when REST is disabled, blocked or broken on this site.
	proto.request = function (body, signal) {
		var self = this;
		var data = window.AFE_DATA || {};
		if (!data.restUrl || Filter.restUnavailable) { return this.requestAjax(body, signal); }
		var params = new URLSearchParams(body);
		params.delete('action');
		// `context` has a meaning of its own in the WordPress REST API.
		params.set('token', params.get('context') || '');
		params.delete('context');
		var url = data.restUrl + (data.restUrl.indexOf('?') === -1 ? '?' : '&') + params.toString();
		var headers = {Accept: 'application/json'};
		if (data.restNonce) { headers['X-WP-Nonce'] = data.restNonce; }
		return window.fetch(url, {method: 'GET', credentials: 'same-origin', signal: signal, headers: headers}).then(function (response) {
			return response.json().catch(function () { return null; }).then(function (payload) {
				if (payload && typeof payload.success === 'boolean') { return self.unwrap(response, payload); }
				Filter.restUnavailable = true;
				return self.requestAjax(body, signal);
			});
		});
	};
	proto.requestAjax = function (body, signal) {
		var self = this;
		return window.fetch(this.cfg.ajax || (window.AFE_DATA || {}).ajaxUrl, {
			method: 'POST', credentials: 'same-origin', signal: signal,
			headers: {'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'}, body: body.toString()
		}).then(function (response) {
			return response.json().then(function (payload) { return self.unwrap(response, payload); });
		});
	};
	proto.submit = function (closePanel, options) {
		options = options || {};
		if (!this.contextToken) {
			this.commitOnClose = !!closePanel;
			this.suppressUrl = options.history === false;
			var self = this;
			var legacy = original.submit.call(this, closePanel);
			return legacy && legacy.then(function () { self.commitOnClose = false; self.suppressUrl = false; });
		}
		var self = this;
		if (this.timer) { clearTimeout(this.timer); this.timer = null; }
		this.stopPreview();
		this.commitPrice();
		var requestId = ++this.requestId;
		var submitted = copy(this.state);
		var page = options.page || 1;
		if (this.requestController) { this.requestController.abort(); }
		this.requestController = window.AbortController ? new AbortController() : null;
		this.setBusy(true);
		if (this.error) { this.error.hidden = true; }
		return this.request(this.body(submitted, page), this.requestController?.signal).then(function (data) {
			if (requestId !== self.requestId) { return; }
			self.renderPage(data, !!options.append);
			self.appliedState = submitted;
			self.rewritePageLinks();
			self.appliedCounts = copy(data.counts || {});
			self.appliedTotal = data.total;
			self.updateCounts(data.counts || {});
			self.updateResults(self.items.length, data.total);
			self.renderActive();
			self.updateApply(data.total);
			self.updateEmpty(data.total);
			// "Load more" adds to the current page, like the loop's own button: the address stays the same.
			if (options.history !== false && !options.append) { self.writeUrl(submitted); }
			if (closePanel && (self.mobileOpen || self.cfg.closeOnApply)) { self.commitOnClose = true; self.closePanel(); self.commitOnClose = false; }
			self.fireUpdate();
		}).catch(function (error) {
			if (requestId === self.requestId && error.name !== 'AbortError') { self.showError(error.afeUserMessage ? error.message : (self.cfg.requestErrorText || 'Loading products failed. Please try again.')); }
		}).then(function () {
			if (requestId === self.requestId) { self.setBusy(false); self.requestController = null; }
		});
	};
	proto.renderPage = function (data, append) {
		var parsed = new DOMParser().parseFromString(data.html || '', 'text/html');
		var source = data.renderer === 'elementor' ? parsed.querySelector('.elementor-loop-container') : parsed.body;
		if (!source && data.ids.length) { throw new Error(this.cfg.requestErrorText); }
		var destination = this.target.matches('.elementor-loop-container, .products') ? this.target : this.target.querySelector('.elementor-loop-container, .products') || this.target;
		// Swiper owns its wrapper; replace its slides while keeping that wrapper alive.
		if (destination.querySelector(':scope > .swiper-wrapper')) { destination = destination.querySelector(':scope > .swiper-wrapper'); }
		var cards = source ? this.collectItems(source) : [];
		if (cards.length < data.ids.length) { throw new Error(this.cfg.requestErrorText || 'Product card rendering failed'); }
		if (!append) { destination.replaceChildren(); this.items = []; }
		var existing = new Set(this.items.map(function (item) { return item.id; }));
		var added = [];
		cards.forEach(function (item) {
			if (existing.has(item.id)) { return; }
			existing.add(item.id);
			var clone = document.importNode(item.el, true);
			destination.appendChild(clone);
			this.items.push({id: item.id, el: clone});
			added.push(clone);
		}, this);
		// Elementor prints product-specific dynamic styles outside the card wrapper.
		nodes(parsed, 'style').forEach(function (style) { destination.appendChild(document.importNode(style, true)); });
		var handlers = window.elementorFrontend?.elementsHandler;
		if (handlers && window.jQuery) {
			added.forEach(function (card) { [card].concat(nodes(card, '.elementor-element')).forEach(function (node) { handlers.runReadyTrigger(window.jQuery(node)); }); });
		}
		this.target.classList.toggle('afe-target--empty', !data.total);
		this.page = data.page;
		this.pages = data.pages;
		this.syncPagination(parsed, data);
	};

	proto.renderActive = function () {
		if (!this.active) { return; }
		this.active.replaceChildren();
		var self = this;
		var state = this.appliedState || this.state;
		function add(text, descriptor) {
			var button = element('button', 'afe__active-chip', text + ' ×');
			button.dataset.afeRemove = JSON.stringify(descriptor);
			button.setAttribute('aria-label', self.label('remove') + ' ' + text);
			self.active.appendChild(button);
		}
		function inputLabel(input) { return input?.closest('label')?.querySelector('.afe__option-label')?.textContent || input?.value || ''; }
		if (state.cat) { add(nodes(this.root, '[data-afe-cat]').find(function (node) { return node.dataset.afeCat === state.cat; })?.textContent.trim() || state.cat, {type: 'cat'}); }
		state.cats.forEach(function (slug) { add(inputLabel(nodes(self.root, '[data-afe-cat-filter]').find(function (input) { return input.value === slug; })), {type: 'cats', slug: slug}); });
		Object.keys(state.attrs).forEach(function (taxonomy) {
			state.attrs[taxonomy].forEach(function (slug) {
				var input = nodes(self.root, '[data-afe-attr]').find(function (node) { return node.dataset.afeAttr === taxonomy && node.value === slug; });
				var title = input?.closest('.afe__group')?.querySelector('.afe__group-title')?.textContent || taxonomy;
				add(title + ': ' + (inputLabel(input) || slug), {type: 'attr', taxonomy: taxonomy, slug: slug});
			});
		});
		if (state.stock) { add(nodes(this.root, '[data-afe-stock]').find(function (node) { return node.dataset.afeStock === state.stock; })?.textContent || state.stock, {type: 'stock'}); }
		['onSale', 'featured'].forEach(function (key) {
			if (state[key]) { var input = self.root.querySelector('[data-afe-toggle="' + (key === 'onSale' ? 'on_sale' : key) + '"]'); add(inputLabel(input), {type: key}); }
		});
		if (this.priceActive(state)) { add(this.label('price') + ': ' + number(state.min) + ' – ' + number(state.max), {type: 'price'}); }
		if (this.active.children.length) { add(this.label('clear'), {type: 'all'}); }
	};
	proto.priceActive = function (state) { return (state.min !== null && state.min !== this.priceMin) || (state.max !== null && state.max !== this.priceMax); };
	proto.removeFilter = function (descriptor) {
		this.state = copy(this.appliedState || this.state);
		var state = this.state;
		if (descriptor.type === 'all') { this.reset(); return; }
		if (descriptor.type === 'attr') { state.attrs[descriptor.taxonomy] = state.attrs[descriptor.taxonomy].filter(function (slug) { return slug !== descriptor.slug; }); }
		else if (descriptor.type === 'cats') { state.cats = state.cats.filter(function (slug) { return slug !== descriptor.slug; }); }
		else if (descriptor.type === 'price') { state.min = this.rangeMin ? this.priceMin : null; state.max = this.rangeMax ? this.priceMax : null; }
		else { state[descriptor.type] = ['featured', 'onSale'].includes(descriptor.type) ? false : ''; }
		this.restoreControls();
		this.submit(false);
	};
	proto.restoreControls = function () {
		var state = this.state;
		nodes(this.root, '[data-afe-attr]').forEach(function (input) { input.checked = (state.attrs[input.dataset.afeAttr] || []).includes(input.value); });
		nodes(this.root, '[data-afe-cat-filter]').forEach(function (input) { input.checked = state.cats.includes(input.value); });
		nodes(this.root, '[data-afe-toggle]').forEach(function (input) { input.checked = !!state[input.dataset.afeToggle === 'on_sale' ? 'onSale' : 'featured']; });
		nodes(this.root, '[data-afe-cat]').forEach(function (node) { var active = node.dataset.afeCat === state.cat; node.classList.toggle('is-active', active); node.setAttribute('aria-current', String(active)); });
		nodes(this.root, '[data-afe-stock]').forEach(function (node) { node.classList.toggle('is-active', node.dataset.afeStock === state.stock); });
		if (this.sortInput) { this.sortInput.value = state.sort; }
		if (this.rangeMin) {
			this.rangeMin.value = state.min; this.rangeMax.value = state.max;
			this.inputMin.value = number(state.min); this.inputMax.value = number(state.max);
			this.paintRange();
		}
		this.refreshOptions();
	};
	proto.reset = function () {
		if (!this.defaults) { return original.reset.call(this); }
		this.state = copy(this.defaults);
		this.restoreControls();
		if (this.mobileOpen) { this.schedulePreview(); return; }
		return this.submit(false);
	};
	proto.applyResult = function (data) {
		original.applyResult.call(this, data);
		this.appliedState = copy(this.state);
		this.appliedCounts = copy(data.counts || {});
		this.renderActive();
		this.updateEmpty(data.total);
		this.writeUrl(this.appliedState);
	};
	proto.updateEmpty = function (total) {
		if (!this.empty) { return; }
		this.empty.classList.toggle('is-visible', !total);
		this.empty.replaceChildren(element('p', '', this.cfg.emptyText || 'No products match these filters.'));
		if (!total) {
			if (this.priceActive(this.appliedState || this.state)) { var price = element('button', 'afe__btn afe__btn-reset', this.label('removePrice')); price.dataset.afeClearPrice = '1'; this.empty.appendChild(price); }
			var clear = element('button', 'afe__btn afe__btn-reset', this.label('clear')); clear.dataset.afeClearAll = '1'; this.empty.appendChild(clear);
		}
	};

	proto.readUrl = function () {
		this.state = copy(this.defaults);
		var raw = new URL(window.location.href).searchParams.get(this.urlKey);
		this.hasUrlState = !!raw;
		this.page = this.nativePage || 1;
		if (raw) {
			try {
				var saved = JSON.parse(raw);
				var state = this.state;
				var cats = nodes(this.root, '[data-afe-cat]').map(function (node) { return node.dataset.afeCat; });
				if (cats.includes(saved.cat)) { state.cat = saved.cat; }
				state.cats = nodes(this.root, '[data-afe-cat-filter]').filter(function (node) { return Array.isArray(saved.cats) && saved.cats.includes(node.value); }).map(function (node) { return node.value; });
				state.attrs = {};
				nodes(this.root, '[data-afe-attr]').forEach(function (input) {
					var taxonomy = input.dataset.afeAttr;
					if (Array.isArray(saved.attrs?.[taxonomy]) && saved.attrs[taxonomy].includes(input.value)) { (state.attrs[taxonomy] || (state.attrs[taxonomy] = [])).push(input.value); }
				});
				if (nodes(this.root, '[data-afe-stock]').some(function (node) { return node.dataset.afeStock === saved.stock; })) { state.stock = saved.stock; }
				state.onSale = !!this.root.querySelector('[data-afe-toggle="on_sale"]') && saved.onSale === true;
				state.featured = !!this.root.querySelector('[data-afe-toggle="featured"]') && saved.featured === true;
				if (this.sortInput && nodes(this.sortInput, 'option').some(function (node) { return node.value === saved.sort; })) { state.sort = saved.sort; }
				if (this.rangeMin) {
					['min', 'max'].forEach(function (bound) { if (typeof saved[bound] === 'number' && Number.isFinite(saved[bound])) { state[bound] = Math.max(this.priceMin, Math.min(this.priceMax, saved[bound])); } }, this);
					if (state.min > state.max) { var min = state.min; state.min = state.max; state.max = min; }
				}
				this.page = Number.isSafeInteger(saved.page) && saved.page > 0 ? saved.page : 1;
			} catch (_) { this.hasUrlState = false; }
		}
		this.restoreControls();
	};
	proto.stateUrl = function (state, page) {
		var url = new URL(window.location.href);
		var saved = copy(state);
		Object.keys(saved.attrs).forEach(function (key) { if (!saved.attrs[key].length) { delete saved.attrs[key]; } });
		saved.page = page || 1;
		var defaultState = copy(this.defaults); defaultState.page = this.nativePage || 1;
		if (JSON.stringify(saved) === JSON.stringify(defaultState)) { url.searchParams.delete(this.urlKey); }
		else { url.searchParams.set(this.urlKey, JSON.stringify(saved)); }
		return url.href;
	};
	proto.writeUrl = function (state) {
		if (!this.urlKey || this.suppressUrl) { return; }
		var href = this.stateUrl(state, this.page || 1);
		if (href !== window.location.href) { window.history.pushState(null, '', href); }
	};

	proto.decorateOptions = function () {
		var self = this;
		nodes(this.root, '.afe__group[data-taxonomy]').forEach(function (group) {
			var options = group.querySelector('.afe__options');
			if (!options) { return; }
			var taxonomy = group.dataset.taxonomy;
			if ((self.cfg.buttonAttributes || []).includes(taxonomy)) { group.classList.add('afe__group--buttons'); }
			(self.cfg.swatches || []).filter(function (swatch) { return swatch.taxonomy === taxonomy && /^#[a-f0-9]{3,8}$/i.test(swatch.color); }).forEach(function (swatch) {
				var input = nodes(group, 'input[type="checkbox"]').find(function (node) { return node.value === swatch.slug; });
				if (input) { var sample = element('span', 'afe__swatch'); sample.style.backgroundColor = swatch.color; sample.setAttribute('aria-hidden', 'true'); input.after(sample); }
			});
			if (options.children.length > (self.cfg.optionsLimit || 6)) {
				var search = element('input', 'afe__option-search'); search.type = 'search'; search.placeholder = self.label('search'); search.setAttribute('aria-label', self.label('search') + ' ' + (group.querySelector('.afe__group-title')?.textContent || ''));
				options.before(search);
				var more = element('button', 'afe__option-more', self.label('more')); more.setAttribute('aria-expanded', 'false');
				options.after(more);
				search.addEventListener('input', function () { self.refreshOptions(); });
				more.addEventListener('click', function () { group.dataset.expanded = group.dataset.expanded === '1' ? '0' : '1'; self.refreshOptions(); });
			}
		});
		this.refreshOptions();
	};
	proto.refreshOptions = function () {
		var self = this;
		nodes(this.root, '.afe__group[data-taxonomy]').forEach(function (group) {
			var search = group.querySelector('.afe__option-search');
			var text = (search?.value || '').trim().toLocaleLowerCase();
			var expanded = group.dataset.expanded === '1';
			nodes(group, '.afe__option').forEach(function (option, index) {
				var checked = option.querySelector('input').checked;
				option.classList.toggle('is-checked', checked);
				option.hidden = text ? !option.querySelector('.afe__option-label').textContent.toLocaleLowerCase().includes(text) : !expanded && !checked && index >= (self.cfg.optionsLimit || 6);
			});
			var more = group.querySelector('.afe__option-more');
			if (more) { more.hidden = !!text; more.textContent = self.label(expanded ? 'less' : 'more'); more.setAttribute('aria-expanded', String(expanded)); }
		});
	};
	proto.updateCounts = function (counts) {
		original.updateCounts.call(this, counts);
		nodes(this.root, '.afe__option').forEach(function (option) {
			var input = option.querySelector('input');
			var count = option.querySelector('.afe__term-count');
			var taxonomy = option.closest('[data-taxonomy]')?.dataset.taxonomy;
			var termId = input?.dataset.term || count?.dataset.term;
			if (!input || !termId || !taxonomy) { return; }
			var value = (counts[taxonomy] || {})[termId] || 0;
			input.disabled = !value && !input.checked;
			option.classList.toggle('is-unavailable', input.disabled);
		});
		this.refreshOptions();
	};
	proto.updateApply = function (total) {
		var button = this.root.querySelector('.afe__btn-apply');
		if (button) { button.textContent = this.label('apply').replace('{count}', number(total)); }
	};
	proto.stopPreview = function () {
		clearTimeout(this.previewTimer);
		this.previewId = (this.previewId || 0) + 1;
		if (this.previewController) { this.previewController.abort(); this.previewController = null; }
	};
	proto.schedulePreview = function () {
		this.refreshOptions();
		this.stopPreview();
		if (!this.contextToken) { return; }
		var self = this;
		var id = this.previewId;
		this.previewTimer = setTimeout(function () {
			self.previewController = new AbortController();
			self.request(self.body(self.state, 1, true), self.previewController.signal).then(function (data) {
				if (id !== self.previewId) { return; }
				self.updateApply(data.total);
				self.updateCounts(data.counts || {});
			}).catch(function (error) { if (id === self.previewId && error.name !== 'AbortError') { self.showError(error.afeUserMessage ? error.message : (self.cfg.requestErrorText || 'Loading products failed. Please try again.')); } });
		}, 300);
	};
	proto.autoSubmit = function () {
		this.refreshOptions();
		if (this.mobileOpen || !this.cfg.autoApply) { this.schedulePreview(); }
		else { original.autoSubmit.call(this); }
	};

	proto.installMobile = function () {
		var self = this;
		this.panel = this.root.querySelector('.afe__panel');
		if (!this.panel || this.mode === 'inline') { return; }
		this.panel.inert = this.root.classList.contains('is-collapsed');
		var toggle = this.root.querySelector('.afe__toggle');
		if (toggle && this.panel.id) { toggle.setAttribute('aria-controls', this.panel.id); }
		var close = element('button', 'afe__panel-close', this.label('close') + ' ×');
		this.panel.prepend(close);
		close.addEventListener('click', function () { self.closePanel(); });
		this.dialog = element('dialog', 'afe__mobile-dialog');
		this.dialog.setAttribute('aria-label', toggle?.textContent || this.label('close'));
		this.root.appendChild(this.dialog);
		this.dialog.addEventListener('cancel', function (event) { event.preventDefault(); self.closePanel(); });
		this.dialog.addEventListener('click', function (event) { if (event.target === self.dialog) { self.closePanel(); } });
		window.addEventListener('resize', function () { if (self.root.isConnected && self.mobileOpen && !mobile()) { self.closePanel(); } });
	};
	proto.togglePanel = function () {
		if (!this.panel || this.mode === 'inline') { return original.togglePanel.call(this); }
		if (!this.root.classList.contains('is-collapsed')) { this.closePanel(); return; }
		original.togglePanel.call(this);
		this.panel.inert = false;
		if (mobile() && this.dialog?.showModal) {
			this.mobileOpen = true;
			this.draftBase = copy(this.appliedState || this.state);
			this.panelHome = document.createComment('afe panel');
			this.panel.before(this.panelHome);
			this.dialog.appendChild(this.panel);
			this.dialog.showModal();
			this.bodyOverflow = document.body.style.overflow;
			document.body.style.overflow = 'hidden';
			this.schedulePreview();
		}
	};
	proto.closePanel = function () {
		if (this.mobileOpen) {
			this.stopPreview();
			if (!this.commitOnClose) {
				this.requestId++;
				if (this.requestController) { this.requestController.abort(); }
				this.setBusy(false);
				this.state = copy(this.draftBase);
				this.restoreControls();
				if (this.appliedCounts) { this.updateCounts(this.appliedCounts); }
				if (typeof this.appliedTotal !== 'undefined') { this.updateApply(this.appliedTotal); }
			}
			this.dialog.close();
			this.panelHome.replaceWith(this.panel);
			document.body.style.overflow = this.bodyOverflow;
			this.mobileOpen = false;
		}
		original.closePanel.call(this);
		if (this.panel) { this.panel.inert = true; }
	};
	// Footer scripts may run after DOMContentLoaded; upgrade instances already booted.
	nodes(document, '.afe[data-afe-init]').forEach(function (root) { root.afeFilter?.upgrade(); });
})();
