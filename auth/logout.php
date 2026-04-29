<?php
session_start();
session_destroy();
header('Location: /khetla/auth/login.php');
exit;
