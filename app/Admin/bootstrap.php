<?php

/**
 * Laravel-admin - admin builder based on Laravel.
 * @author z-song <https://github.com/z-song>
 *
 * Bootstraper for Admin.
 *
 * Here you can remove builtin form field:
 * Encore\Admin\Form::forget(['map', 'editor']);
 *
 * Or extend custom form field:
 * Encore\Admin\Form::extend('php', PHPEditor::class);
 *
 * Or require js and css assets:
 * Admin::css('/packages/prettydocs/css/styles.css');
 * Admin::js('/packages/prettydocs/js/main.js');
 *
 */

use App\Admin\Extensions\Form\TinyEditor;
use App\Admin\Extensions\Form;

Encore\Admin\Form::forget(['map', 'editor']);
Form::extend('tinyEditor', TinyEditor::class);
Form::extend('images', \App\Admin\Extensions\Form\Images::class);
// MathJax configuration and library
Admin::js('/packages/mathjax-config.js');
Admin::js('https://cdn.jsdelivr.net/npm/mathjax@3/es5/tex-mml-chtml.js');
