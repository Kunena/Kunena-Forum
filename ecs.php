<?php

declare(strict_types=1);

use PHP_CodeSniffer\Standards\PSR1\Sniffs\Classes\ClassDeclarationSniff;
use PHP_CodeSniffer\Standards\PSR1\Sniffs\Methods\CamelCapsMethodNameSniff;
use PHP_CodeSniffer\Standards\Squiz\Sniffs\Classes\ValidClassNameSniff;
use PhpCsFixer\Fixer\Basic\NoTrailingCommaInSinglelineFixer;
use PhpCsFixer\Fixer\CastNotation\CastSpacesFixer;
use PhpCsFixer\Fixer\ClassNotation\ClassDefinitionFixer;
use PhpCsFixer\Fixer\Comment\NoTrailingWhitespaceInCommentFixer;
use PhpCsFixer\Fixer\ControlStructure\TrailingCommaInMultilineFixer;
use PhpCsFixer\Fixer\FunctionNotation\NativeFunctionInvocationFixer;
use PhpCsFixer\Fixer\Import\FullyQualifiedStrictTypesFixer;
use PhpCsFixer\Fixer\Import\GlobalNamespaceImportFixer;
use PhpCsFixer\Fixer\Import\OrderedImportsFixer;
use PhpCsFixer\Fixer\LanguageConstruct\CombineConsecutiveIssetsFixer;
use PhpCsFixer\Fixer\LanguageConstruct\CombineConsecutiveUnsetsFixer;
use PhpCsFixer\Fixer\Operator\BinaryOperatorSpacesFixer;
use PhpCsFixer\Fixer\Whitespace\NoWhitespaceInBlankLineFixer;
use PhpCsFixer\Fixer\Whitespace\StatementIndentationFixer;
use Symplify\EasyCodingStandard\Config\ECSConfig;

// The templates mix HTML and PHP: the rules which change their layout are not used there.
$templates = ['*/tmpl/*', '*/layouts/*', '*/site/template/*'];

return ECSConfig::configure()
    ->withPaths([__DIR__ . '/src', __DIR__ . '/tests'])
    // LF on every computer (.gitattributes): the default is the one of the system, CRLF on Windows.
    ->withSpacing(lineEnding: "\n")
    ->withPreparedSets(psr12: true, cleanCode: true)
    ->withRules([
        CamelCapsMethodNameSniff::class,
        CastSpacesFixer::class,
        ClassDeclarationSniff::class,
        CombineConsecutiveIssetsFixer::class,
        CombineConsecutiveUnsetsFixer::class,
        FullyQualifiedStrictTypesFixer::class,
        GlobalNamespaceImportFixer::class,
        NativeFunctionInvocationFixer::class,
        NoTrailingCommaInSinglelineFixer::class,
        NoWhitespaceInBlankLineFixer::class,
        TrailingCommaInMultilineFixer::class,
        ValidClassNameSniff::class,
    ])
    // The values are aligned below each other.
    ->withConfiguredRule(BinaryOperatorSpacesFixer::class, ['default' => 'at_least_single_space'])
    ->withConfiguredRule(ClassDefinitionFixer::class, ['space_before_parenthesis' => true])
    ->withSkip([
        // Code of other projects, kept as they wrote it.
        '*/kunena/External/*',
        NoTrailingWhitespaceInCommentFixer::class => $templates,
        StatementIndentationFixer::class          => $templates,
        NativeFunctionInvocationFixer::class      => [
            ...$templates,
            // The functions of these tests replace the ones of PHP and call them with the backslash.
            '*/ToolsControllerEmptyCachesTest.php',
            '*/KunenaAttachmentDeleteFileTest.php',
            '*/InboxAttachmentsFolderTest.php',
        ],
        // The tests do not follow these rules yet.
        GlobalNamespaceImportFixer::class => ['*/tests/*'],
        OrderedImportsFixer::class        => ['*/tests/*'],
        // These methods are called by their names: by NBBC, the diagnostics, the layouts and the tasks of the requests.
        CamelCapsMethodNameSniff::class => ['*/src/BBCode/*', '*/KunenaDiagnostics.php', '*/KunenaIcons.php', '*/KunenaTemplate.php', '*/site/src/Controllers/TopicsController.php'],
        // Joomla and Kunena load the installer scripts and the template classes by these names; the others have a small second class.
        ClassDeclarationSniff::class => ['*script.php', '*/template.php', '*/KunenaBBCode.php', '*/KunenaProfiler.php', '*/tests/*'],
        // The class of a template has the name of its folder (KunenaTemplateBlue_Eagle5).
        ValidClassNameSniff::class => ['*/admin/script.php', '*/install.script.php', '*/site/template/*/template.php'],
    ]);
