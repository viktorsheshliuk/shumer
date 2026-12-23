function getURLVar(key) {
	var value = [];

	var query = String(document.location).split('?');

	if (query[1]) {
		var part = query[1].split('&');

		for (i = 0; i < part.length; i++) {
			var data = part[i].split('=');

			if (data[0] && data[1]) {
				value[data[0]] = data[1];
			}
		}

		if (value[key]) {
			return value[key];
		} else {
			return '';
		}
	}
}

$(document).ready(function() {
	// Highlight any found errors
	$('.text-danger').each(function() {
		var element = $(this).parent().parent();

		if (element.hasClass('form-group')) {
			element.addClass('has-error');
		}
	});

	// Currency
	$('#form-currency .currency-select').on('click', function(e) {
		e.preventDefault();

		$('#form-currency input[name=\'code\']').val($(this).attr('name'));

		$('#form-currency').submit();
	});

	// Language
	$('#form-language .language-select').on('click', function(e) {
		e.preventDefault();

		$('#form-language input[name=\'code\']').val($(this).attr('name'));

		$('#form-language').submit();
	});

	/* Search */
	$('#search input[name=\'search\']').parent().find('button').on('click', function() {
		var url = $('base').attr('href') + 'index.php?route=product/search';

		var value = $('header #search input[name=\'search\']').val();

		if (value) {
			url += '&search=' + encodeURIComponent(value);
		}

		location = url;
	});

	$('#search input[name=\'search\']').on('keydown', function(e) {
		if (e.keyCode == 13) {
			$('header #search input[name=\'search\']').parent().find('button').trigger('click');
		}
	});

	/* Live search */
	(function() {
		var $box = $('#search');
		var $input = $box.find('input[name=\'search\']');
		var $list = $('<div class="sh-live" role="listbox"></div>').hide().appendTo($box);
		var timer = null, xhr = null, active = -1, last = '';

		function close() {
			$list.hide().empty();
			active = -1;
		}

		function items() {
			return $list.find('a.sh-live-item');
		}

		function setActive(i) {
			var $items = items();

			if (!$items.length) return;

			active = (i + $items.length) % $items.length;
			$items.removeClass('active').eq(active).addClass('active');
		}

		function render(json) {
			$list.empty();

			if (json.categories.length) {
				$list.append($('<div class="sh-live-title"></div>').text(json.text.categories));

				$.each(json.categories, function(i, c) {
					$list.append($('<a class="sh-live-item sh-live-cat"></a>').attr('href', c.href).html(c.name));
				});
			}

			if (json.products.length) {
				$list.append($('<div class="sh-live-title"></div>').text(json.text.products));

				$.each(json.products, function(i, p) {
					var $a = $('<a class="sh-live-item sh-live-prod"></a>').attr('href', p.href);
					var $price = $('<span class="sh-live-price"></span>');

					if (p.special) {
						$price.append($('<s></s>').text(p.price)).append(' ').append($('<b></b>').text(p.special));
					} else if (p.price) {
						$price.text(p.price);
					}

					$a.append($('<img>').attr({src: p.image, alt: '', width: 40, height: 40}));
					$a.append($('<span class="sh-live-name"></span>').html(p.name));
					$a.append($price);
					$list.append($a);
				});

				$list.append($('<a class="sh-live-item sh-live-all"></a>').attr('href', json.all_href).text(json.text.all_results));
			}

			if (!json.categories.length && !json.products.length) {
				$list.append($('<div class="sh-live-empty"></div>').text(json.text.no_results));
			}

			active = -1;
			$list.show();
		}

		function search(q) {
			if (xhr) xhr.abort();

			xhr = $.ajax({
				url: $('base').attr('href') + 'index.php?route=common/search/autocomplete&q=' + encodeURIComponent(q),
				dataType: 'json',
				success: function(json) {
					if ($input.val().trim() === q) render(json);
				}
			});
		}

		$input.attr('autocomplete', 'off').on('input', function() {
			var q = $.trim($input.val());

			clearTimeout(timer);

			if (q.length < 2) {
				if (xhr) xhr.abort();
				last = '';
				close();
				return;
			}

			if (q === last) return;

			last = q;
			timer = setTimeout(function() { search(q); }, 250);
		}).on('focus', function() {
			if ($list.children().length) $list.show();
		}).on('keydown', function(e) {
			if (!$list.is(':visible')) return;

			if (e.keyCode == 40) {
				e.preventDefault();
				setActive(active + 1);
			} else if (e.keyCode == 38) {
				e.preventDefault();
				setActive(active < 0 ? -1 : active - 1);
			} else if (e.keyCode == 27) {
				close();
			} else if (e.keyCode == 13 && active >= 0) {
				e.preventDefault();
				e.stopImmediatePropagation();
				location = items().eq(active).attr('href');
			}
		});

		$(document).on('click', function(e) {
			if (!$(e.target).closest('#search').length) close();
		});
	})();

	// Mobile menu
	function toggleMenu(open) {
		$('body').toggleClass('sh-menu-open', open);
		$('.sh-burger').attr('aria-expanded', open);
	}

	$('.sh-burger').on('click', function() {
		toggleMenu(true);
	});

	$('.sh-close, .sh-overlay').on('click', function() {
		toggleMenu(false);
	});

	$(document).on('keydown', function(e) {
		if (e.keyCode == 27) {
			toggleMenu(false);
		}
	});

	$(window).on('resize', function() {
		if (window.innerWidth >= 992) {
			toggleMenu(false);
		}
	});

	// Sticky mobile header: the search row folds into a magnifier button
	function toggleSearch(open) {
		$('.sh-header').toggleClass('sh-search-open', open);
		$('.sh-search-toggle').attr('aria-expanded', open);
	}

	function updateStickyHeader() {
		var header = $('.sh-header');
		var stuck = window.pageYOffset > ($('.sh-infobar').outerHeight() || 0) + 48;

		if (stuck == header.hasClass('sh-stuck')) {
			return;
		}

		// Keep the row open if someone is typing in it
		toggleSearch(stuck && header.find('#search input').is(':focus'));
		header.toggleClass('sh-stuck', stuck);
	}

	$(window).on('scroll', updateStickyHeader);
	updateStickyHeader();

	$('.sh-search-toggle').on('click', function() {
		var open = !$('.sh-header').hasClass('sh-search-open');

		toggleSearch(open);

		// Focus right in the click handler, otherwise phones do not open the keyboard
		if (open) {
			$('header #search input').trigger('focus');
		}
	});

	// Side cart
	function toggleCart(open) {
		if (open == $('body').hasClass('sh-cart-open')) {
			return;
		}

		$('body').toggleClass('sh-cart-open', open);
		$('.sh-cart-toggle').attr('aria-expanded', open);

		if (open) {
			// the panel is focusable only once it has become visible
			setTimeout(function() {
				$('.sh-cart-close').trigger('focus');
			}, 50);
		} else {
			$('.sh-cart-toggle').trigger('focus');
		}
	}

	$(document).on('click', '.sh-cart-toggle', function() {
		toggleCart(true);
	});

	$(document).on('click', '.sh-cart-close, .sh-cart-overlay', function() {
		toggleCart(false);
	});

	$(document).on('keydown', function(e) {
		if (e.keyCode == 27) {
			toggleCart(false);
		}
	});

	// "Added to cart" popup
	$(document).on('click', '.sh-added-close, .sh-added-continue', function() {
		cart.hideAdded();
	});

	// a click on the backdrop, not inside the box
	$(document).on('click', '.sh-added', function(e) {
		if (e.target === this) {
			cart.hideAdded();
		}
	});

	$(document).on('keydown', function(e) {
		if (e.keyCode == 27) {
			cart.hideAdded();
		}
	});

	// Product List
	$('#list-view').click(function() {
		$('#content .product-grid > .clearfix').remove();

		$('#content .row > .product-grid').attr('class', 'product-layout product-list col-xs-12');
		$('#grid-view').removeClass('active');
		$('#list-view').addClass('active');

		localStorage.setItem('display', 'list');
	});

	// Product Grid
	$('#grid-view').click(function() {
		// What a shame bootstrap does not take into account dynamically loaded columns
		var cols = $('#column-right, #column-left').length;

		if (cols == 2) {
			$('#content .product-list').attr('class', 'product-layout product-grid col-lg-6 col-md-6 col-sm-12 col-xs-12');
		} else if (cols == 1) {
			$('#content .product-list').attr('class', 'product-layout product-grid col-lg-4 col-md-4 col-sm-6 col-xs-12');
		} else {
			$('#content .product-list').attr('class', 'product-layout product-grid col-lg-3 col-md-3 col-sm-6 col-xs-12');
		}

		$('#list-view').removeClass('active');
		$('#grid-view').addClass('active');

		localStorage.setItem('display', 'grid');
	});

	if (localStorage.getItem('display') == 'list') {
		$('#list-view').trigger('click');
		$('#list-view').addClass('active');
	} else {
		$('#grid-view').trigger('click');
		$('#grid-view').addClass('active');
	}

	// Checkout
	$(document).on('keydown', '#collapse-checkout-option input[name=\'email\'], #collapse-checkout-option input[name=\'password\']', function(e) {
		if (e.keyCode == 13) {
			$('#collapse-checkout-option #button-login').trigger('click');
		}
	});

	// tooltips on hover
	$('[data-toggle=\'tooltip\']').tooltip({container: 'body'});

	// Makes tooltips work on ajax generated content
	$(document).ajaxStop(function() {
		$('[data-toggle=\'tooltip\']').tooltip({container: 'body'});
	});
});

// Cart add remove functions
var cart = {
	// total is a text like "Товарів: 3 (...)", the badge shows only the number
	'setTotal': function(total) {
		var count = parseInt((String(total).match(/\d+/) || [0])[0], 10);

		$('#cart-total').text(count).toggleClass('hidden', !count);
		$('#cart > button').attr('title', total);
	},
	// Replaces only the panel content, so an open cart stays open
	'reload': function() {
		return $.get('index.php?route=common/cart/info', function(html) {
			cart.render(html);
		});
	},
	'render': function(html) {
		$('#cart .sh-cart-content').replaceWith($('<div>').html(html).find('.sh-cart-content'));

		var title = $('<div>').html(html).find('.sh-cart-toggle').attr('title');

		if (title) {
			cart.setTotal(title);
		}

		cart.fillAdded();
	},
	// The popup shows a copy of the side cart row of the product just added
	'addedId': null,
	'addedFocus': null,
	'fillAdded': function() {
		if (!cart.addedId) {
			return false;
		}

		// only the side cart: the popup is inside #cart too and holds the previous copy
		var item = $('#cart .sh-cart-content .sh-cart-item[data-cart-id="' + cart.addedId + '"]');

		$('#cart .sh-added-list').empty().append(item.clone());

		return item.length > 0;
	},
	'showAdded': function(cart_id) {
		var focus = document.activeElement;

		cart.reload().done(function() {
			cart.addedId = cart_id;

			if (cart.fillAdded()) {
				cart.addedFocus = focus;
				$('body').addClass('sh-added-open');

				// focusable only once visible
				setTimeout(function() {
					$('.sh-added-close').trigger('focus');
				}, 50);
			}
		});
	},
	'hideAdded': function() {
		if (!$('body').hasClass('sh-added-open')) {
			return;
		}

		$('body').removeClass('sh-added-open');
		cart.addedId = null;
		$(cart.addedFocus).trigger('focus');
	},
	// The checkout is recognised by its markup: its SEO URL (/checkout) has no route parameter
	'isCheckout': function() {
		return $('.oct-checkout').length > 0 || getURLVar('route') == 'checkout/cart' || getURLVar('route') == 'checkout/checkout';
	},
	// Cart and checkout pages show the cart themselves, so they have to be reloaded
	'refresh': function() {
		if (cart.isCheckout()) {
			location = 'index.php?route=checkout/checkout';
		} else {
			cart.reload();
		}
	},
	'add': function(product_id, quantity) {
		$.ajax({
			url: 'index.php?route=checkout/cart/add',
			type: 'post',
			data: 'product_id=' + product_id + '&quantity=' + (typeof(quantity) != 'undefined' ? quantity : 1),
			dataType: 'json',
			success: function(json) {
				$('.alert-dismissible, .text-danger').remove();

				if (json['redirect']) {
					location = json['redirect'];
				}

				if (json['success']) {
					cart.setTotal(json['total']);

					cart.showAdded(json['cart_id']);
				}
			},
			error: function(xhr, ajaxOptions, thrownError) {
				alert(thrownError + "\r\n" + xhr.statusText + "\r\n" + xhr.responseText);
			}
		});
	},
	'update': function(key, quantity) {
		$('#cart .sh-cart-content').addClass('sh-busy');

		$.ajax({
			url: 'index.php?route=common/cart/update',
			type: 'post',
			data: 'cart_id=' + key + '&quantity=' + quantity,
			dataType: 'html',
			success: function(html) {
				cart.render(html);

				if (cart.isCheckout()) {
					cart.refresh();
				}
			},
			error: function(xhr, ajaxOptions, thrownError) {
				$('#cart .sh-cart-content').removeClass('sh-busy');

				alert(thrownError + "\r\n" + xhr.statusText + "\r\n" + xhr.responseText);
			}
		});
	},
	'remove': function(key) {
		$.ajax({
			url: 'index.php?route=checkout/cart/remove',
			type: 'post',
			data: 'key=' + key,
			dataType: 'json',
			success: function(json) {
				cart.setTotal(json['total']);

				cart.refresh();
			},
			error: function(xhr, ajaxOptions, thrownError) {
				alert(thrownError + "\r\n" + xhr.statusText + "\r\n" + xhr.responseText);
			}
		});
	}
}

var voucher = {
	'add': function() {

	},
	'remove': function(key) {
		$.ajax({
			url: 'index.php?route=checkout/cart/remove',
			type: 'post',
			data: 'key=' + key,
			dataType: 'json',
			success: function(json) {
				cart.setTotal(json['total']);

				cart.refresh();
			},
			error: function(xhr, ajaxOptions, thrownError) {
				alert(thrownError + "\r\n" + xhr.statusText + "\r\n" + xhr.responseText);
			}
		});
	}
}

var wishlist = {
	'add': function(product_id) {
		$.ajax({
			url: 'index.php?route=account/wishlist/add',
			type: 'post',
			data: 'product_id=' + product_id,
			dataType: 'json',
			success: function(json) {
				$('.alert-dismissible').remove();

				if (json['redirect']) {
					location = json['redirect'];
				}

				if (json['success']) {
					$('#content').parent().before('<div class="alert alert-success alert-dismissible"><i class="fa fa-check-circle"></i> ' + json['success'] + ' <button type="button" class="close" data-dismiss="alert">&times;</button></div>');
				}

				if (json['total']) {
					var count = parseInt((String(json['total']).match(/\d+/) || [0])[0], 10);

					$('.sh-wishlist-count').text(count);
					$('#wishlist-total .sh-wishlist-count').toggleClass('hidden', !count);
					$('#wishlist-total').attr('title', json['total']);
				}

				$('html, body').animate({ scrollTop: 0 }, 'slow');
			},
			error: function(xhr, ajaxOptions, thrownError) {
				alert(thrownError + "\r\n" + xhr.statusText + "\r\n" + xhr.responseText);
			}
		});
	},
	'updateCount': function(total) {
		if (!total) {
			return;
		}

		var count = parseInt((String(total).match(/\d+/) || [0])[0], 10);

		$('.sh-wishlist-count').text(count);
		$('#wishlist-total .sh-wishlist-count').toggleClass('hidden', !count);
		$('#wishlist-total').attr('title', total);
	},
	// floating notice, same markup/look as prNotify() in the checkout (#sc-notify)
	'notify': function(html) {
		var $box = $('#sc-notify');

		if (!$box.length) {
			$box = $('<div id="sc-notify"></div>').appendTo('body');
		}

		var $item = $('<div class="sc-notify-item sc-notify-success"></div>').html(html).appendTo($box);

		setTimeout(function() {
			$item.fadeOut(300, function() { $item.remove(); });
		}, 5000);

		$item.on('click', function(e) {
			if (!$(e.target).closest('a').length) {
				$item.remove();
			}
		});
	},
	// heart on a product card: add / remove without alert and without scrolling
	'toggle': function(btn, product_id) {
		var $cards = $('.pc-wish[data-product-id="' + product_id + '"]');
		var adding = !$(btn).hasClass('is-active');

		$cards.toggleClass('is-active', adding);

		$.ajax({
			url: 'index.php?route=account/wishlist/' + (adding ? 'add' : 'remove'),
			type: 'post',
			data: 'product_id=' + product_id,
			dataType: 'json',
			success: function(json) {
				if (json['redirect']) {
					location = json['redirect'];

					return;
				}

				if (!json['total']) {
					$cards.toggleClass('is-active', !adding);

					return;
				}

				wishlist.updateCount(json['total']);

				if (json['success']) {
					wishlist.notify(json['success']);
				}
			},
			error: function() {
				$cards.toggleClass('is-active', !adding);
			}
		});
	},
	'remove': function() {

	}
}

var compare = {
	'add': function(product_id) {
		$.ajax({
			url: 'index.php?route=product/compare/add',
			type: 'post',
			data: 'product_id=' + product_id,
			dataType: 'json',
			success: function(json) {
				$('.alert-dismissible').remove();

				if (json['success']) {
					$('#content').parent().before('<div class="alert alert-success alert-dismissible"><i class="fa fa-check-circle"></i> ' + json['success'] + ' <button type="button" class="close" data-dismiss="alert">&times;</button></div>');

					$('#compare-total').html(json['total']);

					$('html, body').animate({ scrollTop: 0 }, 'slow');
				}
			},
			error: function(xhr, ajaxOptions, thrownError) {
				alert(thrownError + "\r\n" + xhr.statusText + "\r\n" + xhr.responseText);
			}
		});
	},
	'remove': function() {

	}
}

/* Agree to Terms */
$(document).delegate('.agree', 'click', function(e) {
	e.preventDefault();

	$('#modal-agree').remove();

	var element = this;

	$.ajax({
		url: $(element).attr('href'),
		type: 'get',
		dataType: 'html',
		success: function(data) {
			html  = '<div id="modal-agree" class="modal">';
			html += '  <div class="modal-dialog">';
			html += '    <div class="modal-content">';
			html += '      <div class="modal-header">';
			html += '        <button type="button" class="close" data-dismiss="modal" aria-hidden="true">&times;</button>';
			html += '        <h4 class="modal-title">' + $(element).text() + '</h4>';
			html += '      </div>';
			html += '      <div class="modal-body">' + data + '</div>';
			html += '    </div>';
			html += '  </div>';
			html += '</div>';

			$('body').append(html);

			$('#modal-agree').modal('show');
		}
	});
});

// Autocomplete */
(function($) {
	$.fn.autocomplete = function(option) {
		return this.each(function() {
			this.timer = null;
			this.items = new Array();

			$.extend(this, option);

			$(this).attr('autocomplete', 'off');

			// Focus
			$(this).on('focus', function() {
				this.request();
			});

			// Blur
			$(this).on('blur', function() {
				setTimeout(function(object) {
					object.hide();
				}, 200, this);
			});

			// Keydown
			$(this).on('keydown', function(event) {
				switch(event.keyCode) {
					case 27: // escape
						this.hide();
						break;
					default:
						this.request();
						break;
				}
			});

			// Click
			this.click = function(event) {
				event.preventDefault();

				value = $(event.target).parent().attr('data-value');

				if (value && this.items[value]) {
					this.select(this.items[value]);
				}
			}

			// Show
			this.show = function() {
				var pos = $(this).position();

				$(this).siblings('ul.dropdown-menu').css({
					top: pos.top + $(this).outerHeight(),
					left: pos.left
				});

				$(this).siblings('ul.dropdown-menu').show();
			}

			// Hide
			this.hide = function() {
				$(this).siblings('ul.dropdown-menu').hide();
			}

			// Request
			this.request = function() {
				clearTimeout(this.timer);

				this.timer = setTimeout(function(object) {
					object.source($(object).val(), $.proxy(object.response, object));
				}, 200, this);
			}

			// Response
			this.response = function(json) {
				html = '';

				if (json.length) {
					for (i = 0; i < json.length; i++) {
						this.items[json[i]['value']] = json[i];
					}

					for (i = 0; i < json.length; i++) {
						if (!json[i]['category']) {
							html += '<li data-value="' + json[i]['value'] + '"><a href="#">' + json[i]['label'] + '</a></li>';
						}
					}

					// Get all the ones with a categories
					var category = new Array();

					for (i = 0; i < json.length; i++) {
						if (json[i]['category']) {
							if (!category[json[i]['category']]) {
								category[json[i]['category']] = new Array();
								category[json[i]['category']]['name'] = json[i]['category'];
								category[json[i]['category']]['item'] = new Array();
							}

							category[json[i]['category']]['item'].push(json[i]);
						}
					}

					for (i in category) {
						html += '<li class="dropdown-header">' + category[i]['name'] + '</li>';

						for (j = 0; j < category[i]['item'].length; j++) {
							html += '<li data-value="' + category[i]['item'][j]['value'] + '"><a href="#">&nbsp;&nbsp;&nbsp;' + category[i]['item'][j]['label'] + '</a></li>';
						}
					}
				}

				if (html) {
					this.show();
				} else {
					this.hide();
				}

				$(this).siblings('ul.dropdown-menu').html(html);
			}

			$(this).after('<ul class="dropdown-menu"></ul>');
			$(this).siblings('ul.dropdown-menu').delegate('a', 'click', $.proxy(this.click, this));

		});
	}
})(window.jQuery);


// product card: lazy slider images, arrows and dots (works for ajax-loaded cards too)
(function() {
	function loadSlides(card) {
		if (card.getAttribute('data-loaded')) {
			return;
		}

		card.setAttribute('data-loaded', '1');

		var imgs = card.querySelectorAll('img[data-src]');

		for (var i = 0; i < imgs.length; i++) {
			imgs[i].src = imgs[i].getAttribute('data-src');
			imgs[i].removeAttribute('data-src');
		}
	}

	function cardOf(el) {
		return el && el.closest ? el.closest('.product-card') : null;
	}

	['mouseover', 'touchstart', 'focusin'].forEach(function(type) {
		document.addEventListener(type, function(e) {
			var card = cardOf(e.target);

			if (card) {
				loadSlides(card);
			}
		}, {passive: true});
	});

	document.addEventListener('click', function(e) {
		var arrow = e.target.closest ? e.target.closest('.pc-arrow') : null;

		if (!arrow) {
			return;
		}

		var slides = arrow.parentNode.querySelector('.pc-slides');
		var dir = arrow.classList.contains('pc-next') ? 1 : -1;
		var count = slides.children.length;
		var index = Math.round(slides.scrollLeft / slides.clientWidth) + dir;

		index = (index + count) % count;

		slides.scrollTo({left: index * slides.clientWidth, behavior: 'smooth'});
	});

	document.addEventListener('scroll', function(e) {
		var slides = e.target;

		if (!slides.classList || !slides.classList.contains('pc-slides')) {
			return;
		}

		var dots = slides.parentNode.querySelectorAll('.pc-dots span');
		var index = Math.round(slides.scrollLeft / slides.clientWidth);

		for (var i = 0; i < dots.length; i++) {
			dots[i].classList.toggle('active', i === index);
		}
	}, true);
})();

// "Показати ще": append the next page of products without reloading
(function () {
	document.addEventListener('click', function (e) {
		var btn = e.target.closest ? e.target.closest('.load-more__btn') : null;
		if (!btn) return;
		e.preventDefault();
		if (btn.disabled) return;

		var box = btn.closest('[data-load-more]');
		var list = document.querySelector('.category-products');
		if (!box || !list) { location.href = btn.href; return; }

		btn.disabled = true;
		fetch(btn.href, { credentials: 'same-origin' })
			.then(function (r) { if (!r.ok) throw new Error(r.status); return r.text(); })
			.then(function (html) {
				var doc = new DOMParser().parseFromString(html, 'text/html');
				var newList = doc.querySelector('.category-products');
				var newBox = doc.querySelector('[data-load-more]');
				if (!newList || !newBox) throw new Error('no content');

				while (newList.firstElementChild) {
					list.appendChild(newList.firstElementChild);
				}
				box.innerHTML = newBox.innerHTML;
			})
			.catch(function () { location.href = btn.href; });
	});
})();

// Сворачиваемое описание категории
(function () {
	document.addEventListener('DOMContentLoaded', function () {
		var box = document.querySelector('[data-collapsible]');
		if (!box) return;
		var text = box.querySelector('.category-description__text');
		var btn = box.querySelector('.category-description__toggle');
		if (!text || !btn) return;
		// Если текст короткий — кнопка не нужна
		if (text.scrollHeight <= text.clientHeight + 4) {
			box.classList.add('is-open');
			btn.hidden = true;
			return;
		}
		btn.addEventListener('click', function () {
			var open = box.classList.toggle('is-open');
			btn.textContent = open ? btn.getAttribute('data-collapse') : btn.getAttribute('data-expand');
		});
	});
})();
