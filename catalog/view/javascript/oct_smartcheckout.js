/* Допоміжні функції OCT SmartCheckout (замінюють функції теми oct_promo). */
(function ($) {
    window.prNotify = function (type, message) {
        var $box = $('#sc-notify');
        if (!$box.length) {
            $box = $('<div id="sc-notify"></div>').appendTo('body');
        }
        var $item = $('<div class="sc-notify-item sc-notify-' + (type === 'danger' ? 'danger' : 'success') + '"></div>').html(message);
        $box.append($item);
        setTimeout(function () { $item.fadeOut(300, function () { $item.remove(); }); }, 5000);
        $item.on('click', function () { $item.remove(); });
    };

    window.masked = function (selector, on) {
        var $el = $(selector);
        if (on) {
            if (!$el.children('.sc-mask').length) {
                $el.append('<div class="sc-mask"><span class="sc-spinner"></span></div>');
            }
        } else {
            $el.children('.sc-mask').remove();
        }
    };

    // Закриття алертів (замість Bootstrap 5 data-bs-dismiss)
    $(document).on('click', '[data-bs-dismiss="alert"]', function () {
        $(this).closest('.alert').remove();
    });
})(jQuery);
