<?php

namespace App\Policies;

class CatalogPolicy extends AdministratorResourcePolicy
{
    protected string $permission = 'catalog.manage';
}
