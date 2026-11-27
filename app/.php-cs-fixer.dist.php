<?php

declare(strict_types=1);

/*
 * Coding standard: Symfony's rule set, strict types, and the owner's house style on top of it:
 * tabs for indentation, no spaces around the concatenation dot (Symfony's own default too) and
 * no padding to line things up. Run: `task lint` (dry run) / `task lint:fix`.
 */
$finder = new PhpCsFixer\Finder()
	->in([__DIR__.'/src', __DIR__.'/tests', __DIR__.'/config', __DIR__.'/migrations'])
	->append([__FILE__])
	->exclude(['var', 'vendor'])
	->notName(['bundles.php', 'reference.php', 'preload.php']);

return new PhpCsFixer\Config()
	->setRiskyAllowed(true)
	->setIndent("\t")
	->setLineEnding("\n")
	->setRules([
		'@Symfony' => true,
		'@Symfony:risky' => true,
		'@PHP84Migration' => true,
		'declare_strict_types' => true,
		'strict_param' => true,
		'strict_comparison' => true,
		'concat_space' => ['spacing' => 'none'],
		'binary_operator_spaces' => ['default' => 'single_space'],
		'ordered_imports' => ['sort_algorithm' => 'alpha'],
		'no_unused_imports' => true,
		'phpdoc_to_comment' => false,
		'phpdoc_summary' => false,
		'global_namespace_import' => ['import_classes' => false, 'import_constants' => false, 'import_functions' => false],
		'native_function_invocation' => false,
		'nullable_type_declaration_for_default_null_value' => true,
		'trailing_comma_in_multiline' => ['elements' => ['arrays', 'arguments', 'parameters']],
	])
	->setFinder($finder)
	->setCacheFile(__DIR__.'/var/.php-cs-fixer.cache');
