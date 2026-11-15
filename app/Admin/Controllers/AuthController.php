<?php

namespace App\Admin\Controllers;

use Encore\Admin\Controllers\AuthController as BaseAuthController;

class AuthController extends BaseAuthController
{
    /**
     * Redirect after successful login.
     */
    protected function redirectPath()
    {
        return admin_url(
            config('admin.auth.redirect_after_login', 'user')
        );
    }
}
