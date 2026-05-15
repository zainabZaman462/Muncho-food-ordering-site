<?php
require_once __DIR__ . '/../includes/init.php';

logout_all(['success', 'You have been logged out of the rider portal.']);
redirect('index.php');
