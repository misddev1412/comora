<?php

namespace Tests;

abstract class AdminTestCase extends TestCase
{
    /** Boot like the admin container: admin surface, Vietnamese locale (Dockerfile admin stage sets APP_LOCALE=vi). */
    public function createApplication()
    {
        $previous = [];
        foreach (['APP_SURFACE' => 'admin', 'APP_LOCALE' => 'vi'] as $key => $value) {
            $previous[$key] = $_SERVER[$key] ?? null;
            $_SERVER[$key] = $value;
        }

        try {
            return parent::createApplication();
        } finally {
            foreach ($previous as $key => $value) {
                if ($value === null) {
                    unset($_SERVER[$key]);
                } else {
                    $_SERVER[$key] = $value;
                }
            }
        }
    }
}
