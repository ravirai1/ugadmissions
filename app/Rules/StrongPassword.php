<?php

namespace App\Rules;

use Illuminate\Validation\Rules\Password;

class StrongPassword
{
    /** Applicants: 8+ characters with upper and lower case, a number and a symbol, and not in a known data breach. */
    public static function rule(): Password
    {
        return self::breachChecked(Password::min(8)->max(64)->letters()->mixedCase()->numbers()->symbols());
    }

    /** Staff: the same, with at least 12 characters. */
    public static function staff(): Password
    {
        return self::breachChecked(Password::min(12)->max(64)->letters()->mixedCase()->numbers()->symbols());
    }

    /**
     * Refuses passwords found in public breach lists (Have I Been Pwned). Only the first five characters of the
     * password's SHA-1 hash are sent, never the password. If the service cannot be reached the password is allowed.
     */
    private static function breachChecked(Password $rule): Password
    {
        return config('security.check_breached_passwords') ? $rule->uncompromised() : $rule;
    }
}
