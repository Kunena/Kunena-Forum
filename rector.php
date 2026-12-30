<?php

declare(strict_types=1);

use Rector\CodeQuality\Rector\Assign\CombinedAssignRector;
use Rector\CodeQuality\Rector\BooleanAnd\RepeatedAndNotEqualToNotInArrayRector;
use Rector\CodeQuality\Rector\BooleanOr\RepeatedOrEqualToInArrayRector;
use Rector\CodeQuality\Rector\Catch_\ThrowWithPreviousExceptionRector;
use Rector\CodeQuality\Rector\ClassMethod\ExplicitReturnNullRector;
use Rector\CodeQuality\Rector\ClassMethod\InlineArrayReturnAssignRector;
use Rector\CodeQuality\Rector\Empty_\SimplifyEmptyCheckOnEmptyArrayRector;
use Rector\CodeQuality\Rector\Equal\UseIdenticalOverEqualWithSameTypeRector;
use Rector\CodeQuality\Rector\FuncCall\ChangeArrayPushToArrayAssignRector;
use Rector\CodeQuality\Rector\Identical\SimplifyArraySearchRector;
use Rector\CodeQuality\Rector\If_\ArrayExplicitBoolCompareRector;
use Rector\CodeQuality\Rector\If_\ExplicitNullableObjectInstanceRector;
use Rector\CodeQuality\Rector\If_\SimplifyIfReturnBoolRector;
use Rector\CodeQuality\Rector\Ternary\UnnecessaryTernaryExpressionRector;
use Rector\CodingStyle\Rector\Assign\SplitDoubleAssignRector;
use Rector\CodingStyle\Rector\FuncCall\StrictArraySearchRector;
use Rector\CodingStyle\Rector\FuncCall\StrictInArrayRector;
use Rector\Config\RectorConfig;
use Rector\DeadCode\Rector\Assign\RemoveUnusedVariableAssignRector;
use Rector\DeadCode\Rector\Cast\RecastingRemovalRector;
use Rector\EarlyReturn\Rector\If_\ChangeIfElseValueAssignToEarlyReturnRector;
use Rector\EarlyReturn\Rector\If_\RemoveAlwaysElseRector;
use Rector\PHPUnit\CodeQuality\Rector\MethodCall\AssertCompareOnCountableWithMethodToAssertCountRector;
use Rector\PHPUnit\CodeQuality\Rector\MethodCall\AssertEmptyNullableObjectToAssertInstanceofRector;
use Rector\PHPUnit\PHPUnit120\Rector\MethodCall\ExplicitMockExpectsCallRector;
use Rector\PHPUnit\PHPUnit90\Rector\MethodCall\AssertRegExpRector;
use Rector\Php55\Rector\String_\StringClassNameToClassConstantRector;
use Rector\Php80\Rector\Switch_\ChangeSwitchToMatchRector;
use Rector\Php81\Rector\Array_\ArrayToFirstClassCallableRector;
use Rector\TypeDeclaration\Rector\ArrowFunction\AddArrowFunctionReturnTypeRector;
use Rector\TypeDeclaration\Rector\ClassLike\OwnClassNameToSelfRector;
use Rector\TypeDeclaration\Rector\ClassLike\OwnClassTypeToSelfRector;
use Rector\TypeDeclaration\Rector\Closure\AddClosureNeverReturnTypeRector;
use Rector\TypeDeclaration\Rector\Closure\AddClosureVoidReturnTypeWhereNoReturnRector;
use Rector\TypeDeclaration\Rector\Closure\ClosureReturnTypeRector;
use Rector\TypeDeclaration\Rector\FuncCall\AddArrayFunctionClosureParamTypeRector;
use Rector\TypeDeclaration\Rector\FuncCall\AddArrowFunctionParamArrayWhereDimFetchRector;
use Rector\ValueObject\PhpVersion;

return RectorConfig::configure()
    ->withPaths([__DIR__ . '/src', __DIR__ . '/tests'])
    ->withSkip([
        // Code of other projects, kept as they wrote it.
        __DIR__ . '/src/libraries/kunena/External',
        // The closure checks the type of the value itself.
        AddArrayFunctionClosureParamTypeRector::class => [
            __DIR__ . '/src/libraries/kunena/src/Forum/Message/KunenaMessageQuotes.php',
            __DIR__ . '/src/libraries/kunena/src/User/KunenaUserHelper.php',
        ],
        ArrayToFirstClassCallableRector::class => [
            // Nbbc takes an array as a callback and any other value as a template.
            __DIR__ . '/src/libraries/kunena/src/BBCode/KunenaBBCode.php',
            __DIR__ . '/src/libraries/kunena/src/Log/KunenaLog.php',
            __DIR__ . '/tests',
        ],
        // Each case changes the query, there is no value to match.
        ChangeSwitchToMatchRector::class => [__DIR__ . '/src/libraries/kunena/src/Forum/Topic/KunenaTopicFinder.php'],
        RecastingRemovalRector::class => [
            // The start has no native type, the cast makes it a number.
            __DIR__ . '/src/libraries/kunena/src/Pagination/KunenaPagination.php',
            // The casts guard values written into the SQL.
            __DIR__ . '/src/admin/src/Model/LogsModel.php',
            __DIR__ . '/src/libraries/kunena/src/Tools/KunenaUserMerge.php',
            __DIR__ . '/src/libraries/kunena/src/User/KunenaBan.php',
            // Only a docblock gives the type of the value.
            __DIR__ . '/src/libraries/kunena/src/Forum/Topic/KunenaTopic.php',
            __DIR__ . '/src/libraries/kunena/src/Install/KunenaSchemaUpdate.php',
            __DIR__ . '/src/libraries/kunena/src/Tools/KunenaFindReplace.php',
            __DIR__ . '/src/libraries/kunena/src/Tools/KunenaMailPreview.php',
            __DIR__ . '/src/libraries/kunena/src/Tools/KunenaPermissionCheck.php',
        ],
        // A comment there refers to the variables of the cache.
        RemoveUnusedVariableAssignRector::class => [__DIR__ . '/src/site/src/View/Common/HtmlView.php'],
        // The ids of the database can be strings, the searched one is a number.
        StrictArraySearchRector::class => [__DIR__ . '/src/libraries/kunena/src/Table/KunenaTableMap.php'],
        // The tests name classes in strings on purpose.
        StringClassNameToClassConstantRector::class => [__DIR__ . '/tests'],
    ])
    ->withPhpVersion(PhpVersion::PHP_84)
    ->withPhpSets(php84: true)
    ->withPreparedSets(deadCode: true)
    ->withRules([
        AddArrayFunctionClosureParamTypeRector::class,
        AddArrowFunctionParamArrayWhereDimFetchRector::class,
        AddArrowFunctionReturnTypeRector::class,
        AddClosureNeverReturnTypeRector::class,
        AddClosureVoidReturnTypeWhereNoReturnRector::class,
        ArrayExplicitBoolCompareRector::class,
        AssertCompareOnCountableWithMethodToAssertCountRector::class,
        AssertEmptyNullableObjectToAssertInstanceofRector::class,
        AssertRegExpRector::class,
        ChangeArrayPushToArrayAssignRector::class,
        ChangeIfElseValueAssignToEarlyReturnRector::class,
        ClosureReturnTypeRector::class,
        CombinedAssignRector::class,
        ExplicitMockExpectsCallRector::class,
        ExplicitNullableObjectInstanceRector::class,
        ExplicitReturnNullRector::class,
        InlineArrayReturnAssignRector::class,
        OwnClassNameToSelfRector::class,
        OwnClassTypeToSelfRector::class,
        RemoveAlwaysElseRector::class,
        RepeatedAndNotEqualToNotInArrayRector::class,
        RepeatedOrEqualToInArrayRector::class,
        SimplifyArraySearchRector::class,
        SimplifyEmptyCheckOnEmptyArrayRector::class,
        SimplifyIfReturnBoolRector::class,
        SplitDoubleAssignRector::class,
        StrictArraySearchRector::class,
        StrictInArrayRector::class,
        ThrowWithPreviousExceptionRector::class,
        UnnecessaryTernaryExpressionRector::class,
        UseIdenticalOverEqualWithSameTypeRector::class,
    ]);
