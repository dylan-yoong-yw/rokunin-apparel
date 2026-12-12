<?php
require_once __DIR__ . '/../includes/init.php';

if (is_admin()) {
    redirect('admin/index.php');
}
redirect('pages/login.php');