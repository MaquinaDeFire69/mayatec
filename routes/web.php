<?php

use Illuminate\Support\Facades\Route;

Route::view('/', 'mapa')->name('mapa');
Route::view('/ruta', 'ruta')->name('ruta');
Route::view('/reportar', 'reportar')->name('reportar');
Route::view('/alertas', 'alertas')->name('alertas');
Route::view('/panel', 'panel')->name('panel');
Route::view('/autoridades', 'autoridades')->name('autoridades');
