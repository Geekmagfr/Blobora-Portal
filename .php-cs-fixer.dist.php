<?php

declare(strict_types=1);

$finder = (new PhpCsFixer\Finder())
    ->in([__DIR__.'/src', __DIR__.'/tests', __DIR__.'/public', __DIR__.'/migrations'])
    ->append([__DIR__.'/bin/console'])
    ->name('*.php');

return (new PhpCsFixer\Config())
    ->setRiskyAllowed(true)
    ->setRules([
        '@PSR12' => true,
        '@Symfony' => true,
        'declare_strict_types' => true,
        'yoda_style' => true,
        'native_function_invocation' => false,
        'phpdoc_to_comment' => false,
        'single_line_throw' => false,
        'global_namespace_import' => false,
        'phpdoc_align' => ['align' => 'left'],
    ])
    ->setFinder($finder)
    ->setCacheFile(__DIR__.'/var/cache/.php-cs-fixer.cache');
