<?php

declare(strict_types=1);

/**
 * Coding standard of the Templatest code base.
 *
 * The style is deliberately human-oriented: tabs for indentation, Allman
 * braces, `snake_case` for functions and variables and `CamelCase` for
 * classes.  It is not a PSR-12 consensus, it is what the code reads best as.
 *
 * The keyword `else if` is used instead of `elseif`, the "elseif" rule of
 * php-cs-fixer is switched off for that reason.
 */

$finder = PhpCsFixer\Finder::create()
	->in([__DIR__ . '/src', __DIR__ . '/tests'])
	->name('*.php')
	->ignoreVCSIgnored(true);

return (new PhpCsFixer\Config())
	->setFinder($finder)
	->setIndent("\t")
	->setRiskyAllowed(true)
	->setRules([
		'array_indentation' => true,
		'array_syntax' => ['syntax' => 'short'],
		'blank_line_after_namespace' => true,
		'blank_line_after_opening_tag' => true,
		'blank_line_before_statement' => [
			'statements' => ['return'],
		],
		'braces' => [
			'allow_single_line_anonymous_class_with_empty_body' => true,
			'position_after_control_structures' => 'next',
			'position_after_functions_and_oop_constructs' => 'next',
		],
		'cast_spaces' => true,
		'class_attributes_separation' => [
			'elements' => [
				'const' => 'one',
				'method' => 'one',
				'property' => 'one',
				'trait_import' => 'none',
			],
		],
		'concat_space' => ['spacing' => 'one'],
		'declare_equal_normalize' => true,
		'elseif' => false,
		'encoding' => true,
		'full_opening_tag' => true,
		'function_declaration' => ['closure_fn_spacing' => 'none'],
		'heredoc_to_nowdoc' => true,
		'include' => true,
		'line_ending' => true,
		'logical_operators' => true,
		'method_argument_space' => [
			'on_multiline' => 'ignore',
			'keep_multiple_spaces_after_comma' => false,
		],
		'no_alias_functions' => true,
		'no_blank_lines_after_class_opening' => true,
		'no_closing_tag' => true,
		'no_empty_phpdoc' => true,
		'no_extra_blank_lines' => true,
		'no_leading_import_slash' => true,
		'no_leading_namespace_whitespace' => true,
		'no_mixed_echo_print' => ['use' => 'echo'],
		'no_multiline_whitespace_around_double_arrow' => true,
		'no_short_bool_cast' => true,
		'no_singleline_whitespace_before_semicolons' => true,
		'no_spaces_after_function_name' => true,
		'no_spaces_around_offset' => true,
		'no_superfluous_phpdoc_tags' => false,
		'no_trailing_comma_in_singleline' => true,
		'no_trailing_whitespace' => true,
		'no_unneeded_control_parentheses' => true,
		'no_unused_imports' => true,
		'no_useless_return' => true,
		'no_whitespace_before_comma_in_array' => true,
		'normalize_index_brace' => true,
		'object_operator_without_whitespace' => true,
		'ordered_class_elements' => false,
		'ordered_imports' => ['sort_algorithm' => 'alpha'],
		'phpdoc_indent' => true,
		'phpdoc_inline_tag_normalizer' => true,
		'phpdoc_no_access' => true,
		'phpdoc_no_package' => true,
		'phpdoc_no_useless_inheritdoc' => true,
		'phpdoc_scalar' => true,
		'phpdoc_single_line_var_spacing' => true,
		'phpdoc_summary' => false,
		'phpdoc_tag_type' => ['tags' => ['inheritdoc' => 'inline']],
		'phpdoc_to_comment' => false,
		'phpdoc_trim' => true,
		'phpdoc_types' => true,
		'phpdoc_var_without_name' => true,
		'single_blank_line_at_eof' => true,
		'single_class_element_per_statement' => true,
		'single_import_per_statement' => true,
		'single_line_after_imports' => true,
		'single_line_comment_style' => ['comment_types' => ['hash']],
		'single_quote' => true,
		'space_after_semicolon' => true,
		'standardize_not_equals' => true,
		'statement_indentation' => true,
		'ternary_operator_spaces' => true,
		'trim_array_spaces' => true,
		'types_spaces' => true,
		'unary_operator_spaces' => true,
		'whitespace_after_comma_in_array' => true,
	]);
