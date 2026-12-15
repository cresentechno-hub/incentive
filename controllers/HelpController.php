<?php

class HelpController
{
    public function index(): void
    {
        Auth::require();
        render('help/index', []);
    }
}
