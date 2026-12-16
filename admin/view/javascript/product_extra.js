// Менеджер товарів (catalog/product_extra)
$(function() {
	var $wrapper = $('#product-extra-wrapper');
	var $list = $('#product-extra-list');

	if (!$wrapper.length) {
		return;
	}

	function setCookie(name, value) {
		var date = new Date();

		date.setTime(date.getTime() + 365 * 24 * 60 * 60 * 1000);
		document.cookie = name + '=' + value + '; expires=' + date.toUTCString() + '; path=/';
	}

	function deleteCookie(name) {
		document.cookie = name + '=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/';
	}

	function getCookie(name) {
		var match = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'));

		return match ? match[1] : null;
	}

	function showError(message) {
		var $alert = $('<div class="alert alert-danger alert-dismissible"><button type="button" class="close" data-dismiss="alert">&times;</button><i class="fa fa-exclamation-circle"></i> <span></span></div>');

		// Поверх відкритого вікна блок сторінки не видно
		if ($('.modal:visible').length) {
			alert(message || productExtra.text.error);

			return;
		}

		$alert.find('span').text(message || productExtra.text.error);
		$('#product-extra-alert').html($alert);
		$('html, body').animate({scrollTop: 0}, 200);
	}

	function flash($cell) {
		$cell.addClass('updated');

		setTimeout(function() {
			$cell.removeClass('updated');
		}, 1500);
	}

	// Відповідь сервера без value/success (напр. сторінка входу) - теж помилка
	function send(url, data) {
		var deferred = $.Deferred();

		$.ajax({url: url, type: 'post', data: data, dataType: 'json'}).done(function(json) {
			if (json && !json.error) {
				deferred.resolve(json);
			} else {
				showError(json && json.error);
				deferred.reject();
			}
		}).fail(function() {
			showError();
			deferred.reject();
		});

		return deferred.promise();
	}

	function update($element, field, value) {
		var product_id = $element.closest('tr').data('id');

		return send(productExtra.update, {product_id: product_id, field: field, value: value}).done(function() {
			flash($element.closest('td'));
		});
	}

	function currentUrl() {
		return $list.find('.table-scroll').attr('data-current') || productExtra.list;
	}

	function reload(url) {
		url = url || currentUrl();

		$list.load(url + '&ajaxed=1', function() {
			applyColumns();
		});
	}

	function applyColumns() {
		$wrapper.find('input.switcher').each(function() {
			$wrapper.find('.' + this.name).not('input').toggleClass('hide-column', !this.checked);
		});
	}

	function selectedProducts() {
		return $list.find('input[name="selected[]"]:checked').map(function() {
			return this.value;
		}).get();
	}

	// Видимість колонок. Перший візит: запам'ятовуємо всі як увімкнені.
	if (getCookie('show-column-checkboxes') === null) {
		$wrapper.find('input.switcher, input.setting[name="popup-edit"]').each(function() {
			setCookie(this.name, 1);
		});

		setCookie('show-column-checkboxes', 1);
		$wrapper.find('.column-switcher').show();
	}

	$wrapper.on('change', 'input.switcher, input.setting', function() {
		if (this.checked) {
			setCookie(this.name, 1);
		} else {
			deleteCookie(this.name);
		}

		applyColumns();
	});

	$wrapper.on('click', '.columns-button', function() {
		var $switcher = $wrapper.find('.column-switcher');
		var visible = $switcher.is(':visible');

		$switcher.toggle();
		setCookie('show-column-checkboxes', visible ? 2 : 1);
	});

	$wrapper.on('click', '.settings-button', function() {
		$wrapper.find('.settings-box').toggle();
	});

	// Фільтри, сортування, пагінація
	function filter() {
		var url = productExtra.list;

		$list.find('tr.filter-row').find('input[name], select[name]').each(function() {
			var value = $(this).val();

			if (value !== '' && value !== '*') {
				url += '&' + this.name + '=' + encodeURIComponent(value);
			}
		});

		reload(url);
	}

	$list.on('change', 'tr.filter-row .filter', filter);
	$list.on('click', '.button-filter', filter);

	$list.on('keydown', 'tr.filter-row input', function(e) {
		if (e.keyCode == 13) {
			filter();
		}
	});

	$list.on('click', '.button-reset', function() {
		reload(productExtra.list);
	});

	$list.on('click', 'thead a, .pagination a', function(e) {
		e.preventDefault();
		reload($(this).attr('href'));
	});

	$list.on('change', '#rows-per-page', function() {
		reload(currentUrl().replace(/&page=\d+/, '') + '&rows=' + $(this).val());
	});

	$list.on('click', '.check-all', function() {
		$list.find('input[name="selected[]"]').prop('checked', this.checked);
	});

	// Текстові та числові поля
	$list.on('keydown', 'input.edit-field', function(e) {
		if (e.keyCode == 13) {
			$(this).trigger('blur');
		}
	});

	$list.on('focus', 'input.edit-field', function() {
		$(this).closest('td').addClass('editable');
	});

	function save($input) {
		var value = $input.val();

		if (value === String($input.attr('data-orig'))) {
			closePopupInput($input);

			return;
		}

		update($input, $input.attr('data-field'), value).done(function(json) {
			$input.val(json.value).attr('data-orig', json.value);
			$input.siblings('.popup-text').text(json.value);

			if ($input.attr('data-field') == 'quantity') {
				$input.removeClass('red yellow green').addClass(json.value <= 0 ? 'red' : (json.value <= 5 ? 'yellow' : 'green'));
			}

			if ($input.attr('data-field') == 'discount') {
				$input.closest('tr').find('.discount-link').toggleClass('has-discount', json.value !== '');
			}

			if ($input.attr('data-field') == 'special') {
				$input.closest('tr').find('.special-link').toggleClass('has-special', json.value !== '');
			}
		}).fail(function() {
			$input.val($input.attr('data-orig'));
		}).always(function() {
			closePopupInput($input);
		});
	}

	function closePopupInput($input) {
		if ($input.closest('td').hasClass('popup-cell') && !$input.is(':focus')) {
			$input.hide().siblings('.popup-text').show();
		}
	}

	$list.on('blur', 'input.edit-field', function() {
		var $input = $(this);

		$input.closest('td').removeClass('editable');

		// Дату з календаря зберігає подія dp.hide: blur настає ще до вибору
		if (!$input.hasClass('date-field') || !$input.data('DateTimePicker')) {
			save($input);
		}
	});

	$list.on('dp.hide', 'input.date-field', function() {
		save($(this));
	});

	$list.on('keydown', 'input.date-field', function(e) {
		if (e.keyCode == 13 || e.keyCode == 9) {
			save($(this));
		}
	});

	$list.on('click', 'td.popup-cell', function(e) {
		if (!$(e.target).is('input')) {
			$(this).find('.popup-text').hide();
			$(this).find('input').show().trigger('focus');
		}
	});

	function initDate($input) {
		if (!$input.data('DateTimePicker')) {
			$input.datetimepicker({pickTime: false});
			$input.data('DateTimePicker').show();
		}
	}

	$list.on('focus', 'input.date-field', function() {
		initDate($(this));
	});

	// Випадаючі списки (виробник, клас податку тощо)
	$list.on('click', 'td.select-cell', function() {
		var $cell = $(this);

		if ($cell.find('select').length) {
			return;
		}

		var $select = $list.find('tr.filter-row select[name="' + $cell.attr('data-filter') + '"]').clone().removeAttr('name');
		var value = String($cell.attr('data-value'));

		// "Не вибрано" означає 0
		$select.find('option:first').val('0').text('---');
		$select.val(value);

		if ($select.val() === null) {
			$select.val('0');
		}

		function close() {
			if (!$cell.find('select').length) {
				return;
			}

			var option = $cell.find('select option:selected');

			$cell.text(option.val() === '0' ? '' : option.text());
		}

		$select.on('change', function() {
			var selected = $select.val();

			update($select, $cell.attr('data-field'), selected).done(function() {
				$cell.attr('data-value', selected);
				close();
			});
		}).on('blur', function() {
			if (String($select.val()) === String($cell.attr('data-value')) || $select.val() === '0') {
				setTimeout(close, 0);
			}
		});

		$cell.empty().append($select);
		$select.trigger('focus');
	});

	// Категорії
	$list.on('click', 'td.category-cell', function(e) {
		var $cell = $(this);

		if ($cell.find('.category-editor').length || $(e.target).closest('.category-editor').length) {
			return;
		}

		var $select = $list.find('tr.filter-row select[name="filter_category"]').clone().removeAttr('name').removeClass('filter').addClass('form-control');

		$select.find('option:first').remove();
		$select.prop('multiple', true).attr('size', 12);
		$select.val($cell.find('li').map(function() {
			return String($(this).data('id'));
		}).get());

		var $editor = $('<div class="category-editor"></div>');
		var $ok = $('<button type="button" class="btn btn-primary btn-xs"></button>').text(productExtra.text.ok);
		var $cancel = $('<button type="button" class="btn btn-default btn-xs"></button>').text(productExtra.text.cancel);

		$cancel.on('click', function(e) {
			e.stopPropagation();
			$editor.remove();
			$cell.find('ul').show();
		});

		$ok.on('click', function(e) {
			e.stopPropagation();

			var ids = $select.val() || [];

			update($cell.find('ul'), 'category', ids).done(function() {
				var $ul = $cell.find('ul').empty();

				$select.find('option:selected').each(function() {
					$('<li></li>').attr('data-id', this.value).text($(this).text()).appendTo($ul);
				});

				$editor.remove();
				$ul.show();
			});
		});

		$editor.append($select, $ok, ' ', $cancel);
		$cell.find('ul').hide();
		$cell.append($editor);
	});

	// Перемикачі
	$list.on('click', 'a.toggle', function(e) {
		e.preventDefault();

		var $link = $(this);

		update($link, $link.data('field'), '').done(function() {
			var on = !$link.hasClass('included');

			$link.toggleClass('included', on).toggleClass('excluded', !on).text(on ? $link.data('on') : $link.data('off'));
		});
	});

	$list.on('click', 'a.toggle-store', function(e) {
		e.preventDefault();

		var $link = $(this);

		update($link, 'store', $link.data('store')).done(function() {
			$link.toggleClass('included excluded');
		});
	});

	$list.on('click', 'a.featured-link', function(e) {
		e.preventDefault();

		var $link = $(this);

		update($link, 'featured', '').done(function() {
			$link.toggleClass('is-featured');
		});
	});

	// Фото
	$list.on('click', 'a.main-image', function(e) {
		e.preventDefault();

		var $link = $(this);

		$('#modal-image').remove();

		$.ajax({
			url: 'index.php?route=common/filemanager',
			data: {user_token: productExtra.token, target: $link.next().attr('id'), thumb: $link.attr('id')},
			dataType: 'html',
			success: function(html) {
				$('body').append('<div id="modal-image" class="modal">' + html + '</div>');
				$('#modal-image').data('input', $link.next()).modal('show');
			}
		});
	});

	// Файловий менеджер пише значення в поле, але не викликає change
	$(document).on('click', '#modal-image a.thumbnail', function() {
		var $input = $('#modal-image').data('input');

		if ($input) {
			update($input, 'image', $input.val());
		}
	});

	$list.on('click', 'a.image-remove', function(e) {
		e.preventDefault();

		if (!confirm(productExtra.text.confirmImage)) {
			return;
		}

		var $wrap = $(this).closest('.image-wrapper');
		var $img = $wrap.find('img');

		update($wrap, 'image', '').done(function() {
			$img.attr('src', $img.data('placeholder'));
			$wrap.find('input').val('');
		});
	});

	// Масові дії - стандартні методи catalog/product
	$wrapper.on('click', '.bulk-action', function() {
		var action = $(this).data('action');
		var selected = selectedProducts();

		if (!selected.length) {
			return;
		}

		if (action == 'delete' && getCookie('remove-delete-confirmation') != 1 && !confirm(productExtra.text.confirm)) {
			return;
		}

		$.post(productExtra.action.replace('{action}', action), {selected: selected}).done(function() {
			reload();
		}).fail(function() {
			showError();
		});
	});

	$wrapper.on('click', '.button-move', function() {
		var category_id = $wrapper.find('.bulk-category-id').val();
		var selected = selectedProducts();

		if (!category_id || !selected.length) {
			alert(productExtra.text.bulkEmpty);

			return;
		}

		var requests = $.map(selected, function(product_id) {
			return send(productExtra.update, {product_id: product_id, field: 'category', value: [category_id]});
		});

		$.when.apply($, requests).always(function() {
			reload();
		});
	});

	// Вікно знижок та акцій
	$list.on('click', 'a.price-link', function(e) {
		e.preventDefault();

		var url = $(this).attr('href');

		$('#modal-price').remove();

		var $modal = $('<div id="modal-price" class="modal" tabindex="-1"><div class="modal-dialog modal-lg"><div class="modal-content"><div class="modal-body"></div><div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal"></button> <button type="button" class="btn btn-primary price-save"></button></div></div></div></div>');

		$modal.find('.modal-footer .btn-default').text(productExtra.text.cancel);
		$modal.find('.price-save').text(productExtra.text.ok);
		$('body').append($modal);

		$modal.find('.modal-body').load(url, function() {
			$modal.modal('show');
		});

		$modal.on('click', '.price-row-add', function() {
			var $block = $(this).parent();
			var $rows = $block.find('.price-rows');
			var row = Number($rows.attr('data-next'));

			$rows.append($block.find('.price-row-template').html().replace(/--row--/g, row));
			$rows.attr('data-next', row + 1);
		});

		$modal.on('click', '.price-row-remove', function() {
			$(this).closest('tr').remove();
		});

		$modal.on('focus', 'input.date-field', function() {
			initDate($(this));
		});

		$modal.on('click', '.price-save', function() {
			send(url, $modal.find('form').serialize()).done(function() {
				$modal.modal('hide');
				reload();
			});
		});
	});

	// Редагування та додавання товару в popup-вікні
	$wrapper.on('click', 'a.edit-link, a.insert-product', function(e) {
		if (getCookie('popup-edit') != 1) {
			return;
		}

		e.preventDefault();

		var saveUrl = productExtra.add;

		if ($(this).hasClass('edit-link')) {
			saveUrl = productExtra.edit + '&product_id=' + $(this).closest('tr').data('id');
		}

		$('#modal-editor').remove();

		var $modal = $('<div id="modal-editor" class="modal" tabindex="-1"><div class="modal-dialog modal-lg"><div class="modal-content"><div class="modal-body"><iframe frameborder="0"></iframe></div><div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal"></button> <button type="button" class="btn btn-primary editor-save"></button></div></div></div></div>');

		$modal.find('.modal-footer .btn-default').text(productExtra.text.cancel);
		$modal.find('.editor-save').text(productExtra.text.ok);

		var $frame = $modal.find('iframe');

		$frame.on('load', function() {
			$frame.contents().find('head').append($('<link rel="stylesheet" type="text/css" />').attr('href', productExtra.iframeStyle));
		});

		$frame.attr('src', $(this).attr('href'));
		$('body').append($modal);
		$modal.modal('show');

		$modal.on('click', '.editor-save', function() {
			var frame = $frame[0].contentWindow;

			// Переносимо вміст візуального редактора в textarea
			if (frame.jQuery) {
				frame.jQuery('[data-toggle="summernote"]').each(function() {
					if (frame.jQuery(this).data('summernote')) {
						frame.jQuery(this).val(frame.jQuery(this).summernote('code'));
					}
				});
			}

			send(saveUrl, $frame.contents().find('#form-product').serialize()).done(function() {
				$modal.modal('hide');
				$('#product-extra-alert').empty();
				reload();
			});
		});
	});
});
