<?php
// Мінімальний PSR-4 автозавантажувач SDK Нової Пошти (aunhurian/nova-poshta-sdk).
// Залежність guzzlehttp/guzzle підключається через storage/vendor/autoload.php (його вантажить system/startup.php).
spl_autoload_register(function ($class) {
    $prefix = 'AUnhurian\\NovaPoshta\\SDK\\';

    if (strpos($class, $prefix) !== 0) {
        return;
    }

    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

    if (is_file($file)) {
        require_once $file;
    }
});
