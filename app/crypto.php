<?php
/**
 * تشفير المفاتيح السرية (مفاتيح API) قبل تخزينها في قاعدة البيانات.
 * مفتاح التشفير موجود في config.php بس، فلو حد سرق نسخة من قاعدة البيانات مش هيقدر يقرا المفاتيح.
 */

function app_key(): string
{
    $k = app_config()['app_key'] ?? ($GLOBALS['__app_key'] ?? '');
    $raw = base64_decode((string)$k, true);
    if ($raw === false || strlen($raw) !== 32) {
        throw new RuntimeException(t('مفتاح التشفير مش موجود. افتح صفحة setup.php وشغّل التحديث.'));
    }
    return $raw;
}

/** المفتاح الثاني (v2): كل تشفير جديد يستخدمه. القديم app_key يبقى لفك القيم القديمة v1 فقط. */
function app_key2(): ?string
{
    $k = (string)(app_config()['app_key2'] ?? '');
    if ($k === '') return null;
    $raw = base64_decode($k, true);
    return ($raw !== false && strlen($raw) === 32) ? $raw : null;
}

/** أثناء تدوير المفتاح (app/tools/key_rotate.php) يوجد مفتاح ثانٍ للقراءة فقط: القيم المشفرة به تبقى مقروءة حتى يُعاد تشفيرها */
function app_key2_alt(): ?string
{
    $raw = base64_decode((string)(app_config()['app_key2_alt'] ?? ''), true);
    return ($raw !== false && strlen($raw) === 32) ? $raw : null;
}

function new_app_key(): string
{
    return base64_encode(random_bytes(32));
}

function encrypt_secret(string $plain): string
{
    $iv = random_bytes(12);
    $tag = '';
    $k2 = app_key2();
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', $k2 ?? app_key(), OPENSSL_RAW_DATA, $iv, $tag);
    return ($k2 !== null ? 'v2:' : 'v1:') . base64_encode($iv . $tag . $cipher);
}

function decrypt_secret(?string $stored): string
{
    if ($stored === null || $stored === '') {
        return '';
    }
    $ver = substr($stored, 0, 3);
    if ($ver !== 'v1:' && $ver !== 'v2:') {
        return '';
    }
    if ($ver === 'v2:') { $key = app_key2(); if ($key === null) return ''; }
    else { try { $key = app_key(); } catch (Throwable $e) { return ''; } }
    $bin = base64_decode(substr($stored, 3), true);
    if ($bin === false || strlen($bin) < 29) {
        return '';
    }
    $plain = openssl_decrypt(substr($bin, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($bin, 0, 12), substr($bin, 12, 16));
    if ($plain === false && $ver === 'v2:' && ($k = app_key2_alt()) !== null) $plain = openssl_decrypt(substr($bin, 28), 'aes-256-gcm', $k, OPENSSL_RAW_DATA, substr($bin, 0, 12), substr($bin, 12, 16));
    return $plain === false ? '' : $plain;
}

/** يكتب config.php (بيانات القاعدة + مفتاح التشفير) */
function write_config(array $config): void
{
    if (defined('DEMO_MODE') && DEMO_MODE) return; // الديمو مايكتبش إعدادات الإنتاج أبدًا
    $php = "<?php\n// تم إنشاؤه تلقائياً من صفحة التسطيب. لا تشاركه مع أحد ولا تمسحه.\nreturn " . var_export($config, true) . ";\n";
    $tmp = CONFIG_FILE . '.tmp';
    if (file_put_contents($tmp, $php, LOCK_EX) === false || !rename($tmp, CONFIG_FILE)) {
        @unlink($tmp);
        throw new RuntimeException(t('مقدرناش نكتب ملف config.php. اطلب من الاستضافة صلاحية الكتابة على مجلد الموقع.'));
    }
    @chmod(CONFIG_FILE, 0640);
}
