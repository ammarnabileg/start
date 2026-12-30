<?php
/** تحميل المكتبات المضمّنة (من غير Composer) */
spl_autoload_register(function ($class) {
    if (strpos($class, 'Smalot\\PdfParser\\') === 0) {
        $f = __DIR__ . '/smalot-pdfparser/' . str_replace('\\', '/', $class) . '.php';
        if (is_file($f)) require $f;
    } elseif (strpos($class, 'Zxing\\') === 0) { // قارئ رموز QR، رخصة MIT وApache
        require_once __DIR__ . '/zxing-qr/lib/Common/customFunctions.php'; $f = __DIR__ . '/zxing-qr/lib/' . str_replace('\\', '/', substr($class, 6)) . '.php'; if (is_file($f)) require $f;
    }
});
