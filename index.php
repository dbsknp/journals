<?php
if (is_file(__DIR__ . '/app/diag.php')) require_once __DIR__ . '/app/diag.php';
require __DIR__ . '/app/bootstrap.php';
require APP_DIR . '/public.php';
dispatch();
