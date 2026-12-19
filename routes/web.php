<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/events', function () {
    return view('public.events.index');
});

Route::get('/events/{id}', function ($id) {
    return view('public.events.show', ['id' => $id]);
});