<?php

namespace App\Policies;

class ArticlePolicy extends AdministratorResourcePolicy
{
    protected string $permission = 'content.manage';
}
