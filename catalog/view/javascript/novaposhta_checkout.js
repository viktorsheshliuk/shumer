/*
 * Нова Пошта в OCT Smart Checkout: автопошук міста та вибір відділення/поштомата.
 * Працює як "надбудова" над полями city та address_1 блоку #shipping-address-block.
 * Стан (тип методу, вибрані ref-и, тексти) приходить з шаблону в #np-state.
 * Дані: index.php?route=extension/module/shippingdata/getShippingData (довідники з БД).
 */
(function ($) {
    var URL = 'index.php?route=extension/module/shippingdata/getShippingData';

    function ajax(params) {
        return $.ajax({url: URL, data: params, dataType: 'json'});
    }

    // Випадаючий список під полем
    function Dropdown($input) {
        var $wrap = $input.closest('.form-floating');
        if (!$wrap.length) { $wrap = $input.parent(); }
        $wrap.css('position', 'relative');

        var $list = $('<div class="np-dd list-group shadow-sm"></div>').css({
            position: 'absolute', left: 0, right: 0, top: '100%', zIndex: 1060,
            maxHeight: '260px', overflowY: 'auto', display: 'none', background: '#fff'
        }).appendTo($wrap);

        return {
            // items: [{id, text, label, area}] — всё вставляется как текст, значения лежат в .data()
            show: function (items, notFound) {
                $list.empty();
                $.each(items, function (i, item) {
                    var $a = $('<a href="#" class="list-group-item list-group-item-action np-dd-item py-2 fsz-14"></a>')
                        .data('id', item.id)
                        .data('text', item.text)
                        .append(document.createTextNode(item.label));
                    if (item.area) {
                        $a.append(' ').append($('<small class="text-muted"></small>').text(item.area));
                    }
                    $list.append($a);
                });
                if (!items.length) {
                    $list.append($('<div class="list-group-item py-2 fsz-14 text-muted"></div>').text(notFound));
                }
                $list.show();
            },
            hide: function () { $list.hide(); },
            el: $list
        };
    }

    window.npInit = function () {
        var $state = $('#np-state');
        var $block = $('#shipping-address-block');

        if (!$state.length || !$block.length) { return; }

        var type = String($state.data('type'));            // department | parcelbox | courier
        var T = {
            city: $state.data('text-city'), cityHint: $state.data('text-city-hint'),
            dep: $state.data('text-department'), box: $state.data('text-parcelbox'),
            chooseCity: $state.data('text-choose-city'), notFound: $state.data('text-not-found'),
            courier: $state.data('text-courier-address')
        };

        var $city = $block.find('input[name="city"]').first();
        var $addr = $block.find('input[name="address_1"]').first();
        if (!$city.length || !$addr.length) { return; }

        // OpenCart зберігає значення форми з HTML-сутностями (&quot;), а шаблон екранує їх повторно —
        // після перемальовування блоку в полі лишалось би «&quot;». Повертаємо справжні символи.
        $.each([$city, $addr], function (i, $f) {
            var v = $f.val();
            if (v && v.indexOf('&') !== -1) { $f.val($('<textarea></textarea>').html(v).text()); }
        });

        // Для залогіненого клієнта — завжди нова адреса (адреса з книги не містить refs Нової Пошти)
        var $toggle = $block.find('#new-address-toggle');
        if ($toggle.length) {
            $toggle.prop('checked', true);
            $block.find('#new-address-fields').removeClass('d-none').show();
            $block.find('#address-select').closest('.form-floating').hide();
            $toggle.closest('.form-check').hide();
        }

        // Приховані поля refs
        $block.find('input[name="novaposhta_city_ref"], input[name="novaposhta_cn_ref"]').remove();
        var $cityRef = $('<input type="hidden" name="novaposhta_city_ref">').val($state.data('city-ref') || '').appendTo($block);
        var $cnRef = $('<input type="hidden" name="novaposhta_cn_ref">').val($state.data('cn-ref') || '').appendTo($block);

        $city.attr({autocomplete: 'off', placeholder: T.cityHint});
        $block.find('label[for="' + $city.attr('id') + '"]').contents().filter(function () { return this.nodeType === 3; }).first().replaceWith(T.city + ' ');

        var isPickup = (type === 'department' || type === 'parcelbox');
        var depLabel = (type === 'parcelbox') ? T.box : T.dep;

        if (isPickup) {
            $addr.attr({autocomplete: 'off', placeholder: depLabel});
            $block.find('label[for="' + $addr.attr('id') + '"]').contents().filter(function () { return this.nodeType === 3; }).first().replaceWith(depLabel + ' ');
        } else {
            $addr.attr('placeholder', T.courier);
            $block.find('label[for="' + $addr.attr('id') + '"]').contents().filter(function () { return this.nodeType === 3; }).first().replaceWith(T.courier + ' ');
        }

        function syncAddrState() {
            if (!isPickup) { return; }
            var hasCity = !!$cityRef.val();
            $addr.prop('disabled', !hasCity);
            if (!hasCity) { $addr.attr('placeholder', T.chooseCity); } else { $addr.attr('placeholder', depLabel); }
        }
        syncAddrState();

        // ---- Місто ----
        var cityDd = Dropdown($city), cityTimer;

        $city.off('.np').on('input.np', function () {
            var q = $.trim($city.val());
            $cityRef.val('');
            if (isPickup) { $addr.val(''); $cnRef.val(''); }
            syncAddrState();
            clearTimeout(cityTimer);
            if (q.length < 2) { cityDd.hide(); return; }
            cityTimer = setTimeout(function () {
                ajax({action: 'getCities', search: q}).done(function (list) {
                    var items = $.map(list, function (c) {
                        return {
                            id: c.id,
                            text: c.description,
                            label: (c.type ? c.type + ' ' : '') + c.description,
                            area: c.area ? c.area + ' обл.' : ''
                        };
                    });
                    cityDd.show(items, T.notFound);
                });
            }, 250);
        });

        cityDd.el.off('.np').on('click.np', '.np-dd-item', function (e) {
            e.preventDefault();
            $city.val($(this).data('text')).removeClass('error_style');
            $cityRef.val($(this).data('id'));
            cityDd.hide();
            if (isPickup) { $addr.val('').prop('disabled', false).focus(); $cnRef.val(''); }
            syncAddrState();
            if (isPickup) { loadDepartments(''); }
        });

        // ---- Відділення / поштомат ----
        var depDd = isPickup ? Dropdown($addr) : null, depTimer;

        function loadDepartments(q) {
            var cityRef = $cityRef.val();
            if (!cityRef) { return; }
            ajax({action: type === 'parcelbox' ? 'getPoshtomats' : 'getDepartments', filter: cityRef, search: q}).done(function (list) {
                var items = $.map(list, function (d) { return {id: d.id, text: d.description, label: d.description, area: ''}; });
                depDd.show(items, T.notFound);
            });
        }

        if (isPickup) {
            $addr.on('input.np', function () {
                $cnRef.val('');
                clearTimeout(depTimer);
                var q = $.trim($addr.val());
                depTimer = setTimeout(function () { loadDepartments(q); }, 250);
            }).on('focus.np click.np', function () {
                if (!$cnRef.val()) { loadDepartments($.trim($addr.val())); }
            });

            depDd.el.off('.np').on('click.np', '.np-dd-item', function (e) {
                e.preventDefault();
                $addr.val($(this).data('text')).removeClass('error_style');
                $cnRef.val($(this).data('id'));
                depDd.hide();
            });
        }

        // Закриття списків при кліку поза полями
        $(document).off('click.npClose').on('click.npClose', function (e) {
            if (!$(e.target).closest('.np-dd, input[name="city"], input[name="address_1"]').length) {
                $('.np-dd').hide();
            }
        });
    };

    $(function () { if (window.npInit) { window.npInit(); } });
})(jQuery);
