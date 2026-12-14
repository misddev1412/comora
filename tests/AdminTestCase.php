<?php

namespace Tests;

abstract class AdminTestCase extends TestCase
{
    public function createApplication()
    {
        $previous = $_SERVER['APP_SURFACE'] ?? null;
        $_SERVER['APP_SURFACE'] = 'admin';

        try {
            return parent::createApplication();
        } finally {
            if ($previous === null) {
                unset($_SERVER['APP_SURFACE']);
            } else {
                $_SERVER['APP_SURFACE'] = $previous;
            }
        }
    }
}
