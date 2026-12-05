<?php
// Copy OUTSIDE public_html as wemoveglobal-config.php. Never commit actual values.
return [
 'dsn'=>'mysql:host=localhost;dbname=YOUR_DB;charset=utf8mb4',
 'db_user'=>'', 'db_password'=>'',
 'key_base64'=>'', // base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES))
 'admin_password_hash'=>'', // password_hash(strong unique password, PASSWORD_DEFAULT)
 'captcha_secret'=>'', 'captcha_site_key'=>'',
 'captcha_hostname'=>'', // exact hostname configured at CAPTCHA provider
 'registration_enabled'=>false,
 'quote_enabled'=>false,
 'notifications_enabled'=>false,
 'smtp_url'=>'', // provider-confirmed smtp://host:587 (STARTTLS) or smtps://host:465
 'smtp_user'=>'', 'smtp_password'=>'', 'smtp_from'=>'', // authorized sender mailbox

 'policy_version'=>'', 'policy_hash'=>'', // SHA256 of approved account-opening.html
];
