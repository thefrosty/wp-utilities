<?php

declare(strict_types=1);

/**
 * LiteSpeed's function that closes the visitor's connection, which PHP doesn't have on the command line. Tells the
 * test when that happens.
 */
if (!function_exists('litespeed_finish_request')) {
    function litespeed_finish_request(): bool
    {
        do_action('wp_utilities_tests_request_finished');

        return true;
    }
}
