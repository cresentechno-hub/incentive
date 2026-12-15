<?php

class HelpController
{
    public function index(): void
    {
        Auth::require('Admin', 'Manager', 'Agent', 'Finance');
        render('help/index', []);
    }
}
