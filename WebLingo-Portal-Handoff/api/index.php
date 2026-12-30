<?php
/**
 * Entry point on Vercel (see vercel.json). Other servers use ../index.php.
 * Settings come from the project's environment variables.
 */
$_SERVER['SCRIPT_NAME'] = '/index.php';
if (getenv('DB_NAME') === false) {
    putenv('DB_NAME=weblingo'); // no Setup page here: it could not save a file
}
require __DIR__ . '/../index.php';
