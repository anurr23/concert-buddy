<?php

require_once dirname(__DIR__) . '/config/config.php';

if (is_logged_in()) {
    logout_user();
}

session_start();
flash_success('Kamu sudah keluar. Sampai jumpa di konser berikutnya!');
redirect('auth/login.php');
