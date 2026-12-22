<?php
declare(strict_types=1);

// PSR-4 style autoloader: SproutDesk\Services\Billing -> src/Services/Billing.php
spl_autoload_register(function (string $class): void {
    $prefix = 'SproutDesk\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

date_default_timezone_set('Asia/Kolkata');
