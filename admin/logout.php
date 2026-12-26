<?php
session_start();
unset($_SESSION['admin_id'], $_SESSION['admin_user'], $_SESSION['admin_name']);
header("Location: login.php?logout=1");
exit();