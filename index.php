<?php
require_once __DIR__ . "/includes/helpers.php";

if (isset($_SESSION['id_user'], $_SESSION['role'])) {
    if ($_SESSION['role'] === 'admin') {
        redirect("admin/dashboard.php");
    }
    redirect("applicant/dashboard.php");
}

redirect("auth/login.php");
