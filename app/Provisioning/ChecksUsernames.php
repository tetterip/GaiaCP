<?php

namespace App\Provisioning;

/**
 * A panel that would put a new account under a user it already has, instead of refusing the username (CyberPanel).
 * ServiceLifecycle asks first, so a new service never shares the login of someone who was there before it.
 */
interface ChecksUsernames
{
    /** Whether the panel already has a user with this name, with or without accounts of its own. */
    public function usernameTaken(string $username): bool;
}
