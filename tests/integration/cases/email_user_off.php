<?php
/**
 * Disabled user email confirmation case.
 *
 * @package Mudrava\AdminTweaks\Tests
 */

declare(strict_types=1);

require __DIR__ . '/email_user_helper.php';

mudrava_mt_test_user_email_flow( false, 'audit_email_off', 'audit-email-off-new@example.test' );
