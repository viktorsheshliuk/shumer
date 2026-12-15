<?php
// Heading
$_['heading_title']    = 'Нова Пошта';

// Text
$_['text_extension']   = 'Розширення';
$_['text_success']     = 'Налаштування «Нова Пошта» збережено!';
$_['text_edit']        = 'Налаштування доставки «Нова Пошта»';
$_['text_none']        = '— Не вибрано —';
$_['text_all_zones']   = 'Усі зони';

// Tabs
$_['tab_general']      = 'Основні';
$_['tab_methods']      = 'Способи доставки';
$_['tab_sender']       = 'Відправник';
$_['tab_directories']  = 'Довідники';
$_['tab_cron']         = 'Cron та статуси';

// Entry
$_['entry_status']          = 'Статус';
$_['entry_api_key']         = 'API-ключ Нової Пошти';
$_['entry_sort_order']      = 'Порядок сортування';
$_['entry_title']           = 'Назва';
$_['entry_cost']            = 'Вартість доставки';
$_['entry_min_sum']         = 'Мін. сума замовлення';
$_['entry_max_sum']         = 'Макс. сума замовлення';
$_['entry_free_sum']        = 'Безкоштовно від суми';
$_['entry_tax_class']       = 'Податковий клас';
$_['entry_geo_zone']        = 'Геозона';
$_['entry_sender_name']     = 'Назва відправника';
$_['entry_sender_phone']    = 'Телефон відправника';
$_['entry_sender_city']     = 'Місто відправника';
$_['entry_sender_warehouse'] = 'Відділення відправника';
$_['entry_counterparty_ref'] = 'Ref контрагента (відправник)';
$_['entry_contact_ref']     = 'Ref контактної особи';
$_['entry_nalogka_code']    = 'Спосіб оплати «накладений платіж»';
$_['entry_tracking']        = 'Відстежувати статуси за ТТН';
$_['entry_tracking_statuses'] = 'Відстежувати замовлення зі статусами';
$_['entry_cron_key']        = 'Ключ для cron';
$_['entry_status_map']      = 'Відповідність статусів';

// Method names
$_['text_method_department'] = 'До відділення';
$_['text_method_parcelbox']  = 'В поштомат';
$_['text_method_courier']    = 'Кур\'єром';

// Help
$_['help_sender_city']      = 'Почніть вводити назву та оберіть місто зі списку';
$_['help_counterparty_ref'] = 'Ref контрагента-відправника з кабінету Нової Пошти';
$_['help_contact_ref']      = 'Ref контактної особи відправника. Якщо порожньо — береться перша контактна особа контрагента';
$_['help_nalogka_code']     = 'Якщо замовлення оплачується цим способом, у ТТН за замовчуванням додається накладений платіж';
$_['help_free_sum']         = '0 — вимкнено';
$_['help_cron']             = 'Додайте ці URL у cron (wget/curl). Довідники достатньо оновлювати раз на добу, трекінг — кожні 1–3 години';
$_['help_status_map']       = 'Який статус замовлення виставляти, коли ТТН отримала відповідний статус Нової Пошти';

// Button
$_['button_update']         = 'Оновити з API';
$_['button_run_tracking']   = 'Оновити статуси зараз';
$_['button_add_row']        = 'Додати правило';

// Directories
$_['text_regions']          = 'Області';
$_['text_cities']           = 'Міста';
$_['text_departments']      = 'Відділення та поштомати';
$_['text_total']            = 'Записів';
$_['text_updating']         = 'Оновлення, зачекайте… (може тривати кілька хвилин)';
$_['text_updated']          = 'Було: %s, стало: %s';
$_['text_cron_regions']     = 'Області';
$_['text_cron_cities']      = 'Міста';
$_['text_cron_departments'] = 'Відділення';
$_['text_cron_tracking']    = 'Трекінг ТТН';

// Error
$_['error_permission']      = 'У вас немає прав для зміни налаштувань «Нова Пошта»!';
$_['error_warning']         = 'Перевірте форму на помилки!';
$_['error_api_key']         = 'Вкажіть API-ключ!';
$_['error_np_tracking_disabled'] = 'Відстеження статусів вимкнено в налаштуваннях';
$_['error_np_no_orders']    = 'Немає замовлень для відстеження';
