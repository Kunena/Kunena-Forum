<?php

declare(strict_types=1);

use Rector\CodeQuality\Rector\Assign\CombinedAssignRector;
use Rector\CodeQuality\Rector\BooleanAnd\RepeatedAndNotEqualToNotInArrayRector;
use Rector\CodeQuality\Rector\BooleanOr\RepeatedOrEqualToInArrayRector;
use Rector\CodeQuality\Rector\Catch_\ThrowWithPreviousExceptionRector;
use Rector\CodeQuality\Rector\ClassMethod\ExplicitReturnNullRector;
use Rector\CodeQuality\Rector\FuncCall\ChangeArrayPushToArrayAssignRector;
use Rector\CodeQuality\Rector\FunctionLike\SimplifyUselessVariableRector;
use Rector\CodeQuality\Rector\Identical\SimplifyArraySearchRector;
use Rector\CodeQuality\Rector\If_\ExplicitNullableObjectInstanceRector;
use Rector\CodeQuality\Rector\Ternary\UnnecessaryTernaryExpressionRector;
use Rector\CodingStyle\Rector\FuncCall\ConsistentImplodeRector;
use Rector\CodingStyle\Rector\FuncCall\FunctionFirstClassCallableRector;
use Rector\Config\RectorConfig;
use Rector\DeadCode\Rector\ClassMethod\RemoveUselessParamTagRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveUselessReturnTagRector;
use Rector\DeadCode\Rector\Concat\RemoveConcatAutocastRector;
use Rector\DeadCode\Rector\Foreach_\RemoveUnusedForeachKeyRector;
use Rector\DeadCode\Rector\PropertyProperty\RemoveNullPropertyInitializationRector;
use Rector\DeadCode\Rector\Property\RemoveUselessVarTagRector;
use Rector\DeadCode\Rector\Ternary\TernaryToBooleanOrFalseToBooleanAndRector;
use Rector\PHPUnit\CodeQuality\Rector\MethodCall\AssertCompareOnCountableWithMethodToAssertCountRector;
use Rector\PHPUnit\CodeQuality\Rector\MethodCall\AssertEmptyNullableObjectToAssertInstanceofRector;
use Rector\PHPUnit\PHPUnit120\Rector\MethodCall\ExplicitMockExpectsCallRector;
use Rector\Php53\Rector\Ternary\TernaryToElvisRector;
use Rector\Php55\Rector\Class_\ClassConstantToSelfClassRector;
use Rector\Php55\Rector\FuncCall\GetCalledClassToStaticClassRector;
use Rector\Php55\Rector\String_\StringClassNameToClassConstantRector;
use Rector\Php56\Rector\FuncCall\PowToExpRector;
use Rector\Php70\Rector\Ternary\TernaryToNullCoalescingRector;
use Rector\Php70\Rector\Variable\WrapVariableVariableNameInCurlyBracesRector;
use Rector\Php71\Rector\List_\ListToArrayDestructRector;
use Rector\Php73\Rector\FuncCall\ArrayKeyFirstLastRector;
use Rector\Php74\Rector\Assign\NullCoalescingOperatorRector;
use Rector\Php80\Rector\Catch_\RemoveUnusedVariableInCatchRector;
use Rector\Php80\Rector\FuncCall\ClassOnObjectRector;
use Rector\Php80\Rector\Identical\StrEndsWithRector;
use Rector\Php80\Rector\Identical\StrStartsWithRector;
use Rector\Php80\Rector\NotIdentical\StrContainsRector;
use Rector\Php81\Rector\Array_\ArrayToFirstClassCallableRector;
use Rector\Php81\Rector\Property\ReadOnlyPropertyRector;
use Rector\Php83\Rector\ClassConst\AddTypeToConstRector;
use Rector\TypeDeclaration\Rector\ArrowFunction\AddArrowFunctionReturnTypeRector;
use Rector\TypeDeclaration\Rector\ClassLike\OwnClassNameToSelfRector;
use Rector\TypeDeclaration\Rector\ClassLike\OwnClassTypeToSelfRector;
use Rector\TypeDeclaration\Rector\Closure\AddClosureNeverReturnTypeRector;
use Rector\TypeDeclaration\Rector\Closure\AddClosureVoidReturnTypeWhereNoReturnRector;
use Rector\TypeDeclaration\Rector\Closure\ClosureReturnTypeRector;
use Rector\TypeDeclaration\Rector\FuncCall\AddArrayFunctionClosureParamTypeRector;
use Rector\ValueObject\PhpVersion;

return RectorConfig::configure()
    ->withPaths([__DIR__ . '/src', __DIR__ . '/tests'])
    ->withSkip([
        // Code of other projects, kept as they wrote it.
        __DIR__ . '/src/libraries/kunena/External',
        // The closure checks the type of the value itself.
        AddArrayFunctionClosureParamTypeRector::class => [__DIR__ . '/src/libraries/kunena/src/Forum/Message/KunenaMessageQuotes.php'],
        ArrayToFirstClassCallableRector::class => [
            // Nbbc takes an array as a callback and any other value as a template.
            __DIR__ . '/src/libraries/kunena/src/BBCode/KunenaBBCode.php',
            __DIR__ . '/src/libraries/kunena/src/Log/KunenaLog.php',
            __DIR__ . '/tests',
        ],
        // The tests name classes in strings on purpose.
        StringClassNameToClassConstantRector::class => [__DIR__ . '/tests'],
    ])
    ->withPhpVersion(PhpVersion::PHP_84)
    ->withRules([
        AddArrayFunctionClosureParamTypeRector::class,
        AddArrowFunctionReturnTypeRector::class,
        AddClosureNeverReturnTypeRector::class,
        AddClosureVoidReturnTypeWhereNoReturnRector::class,
        AddTypeToConstRector::class,
        ArrayKeyFirstLastRector::class,
        ArrayToFirstClassCallableRector::class,
        AssertCompareOnCountableWithMethodToAssertCountRector::class,
        AssertEmptyNullableObjectToAssertInstanceofRector::class,
        ChangeArrayPushToArrayAssignRector::class,
        ClassConstantToSelfClassRector::class,
        ClassOnObjectRector::class,
        ClosureReturnTypeRector::class,
        CombinedAssignRector::class,
        ConsistentImplodeRector::class,
        ExplicitMockExpectsCallRector::class,
        ExplicitNullableObjectInstanceRector::class,
        ExplicitReturnNullRector::class,
        FunctionFirstClassCallableRector::class,
        GetCalledClassToStaticClassRector::class,
        ListToArrayDestructRector::class,
        NullCoalescingOperatorRector::class,
        OwnClassNameToSelfRector::class,
        OwnClassTypeToSelfRector::class,
        PowToExpRector::class,
        ReadOnlyPropertyRector::class,
        RemoveConcatAutocastRector::class,
        RemoveNullPropertyInitializationRector::class,
        RemoveUnusedForeachKeyRector::class,
        RemoveUnusedVariableInCatchRector::class,
        RemoveUselessParamTagRector::class,
        RemoveUselessReturnTagRector::class,
        RemoveUselessVarTagRector::class,
        RepeatedAndNotEqualToNotInArrayRector::class,
        RepeatedOrEqualToInArrayRector::class,
        SimplifyArraySearchRector::class,
        SimplifyUselessVariableRector::class,
        StrContainsRector::class,
        StrEndsWithRector::class,
        StrStartsWithRector::class,
        StringClassNameToClassConstantRector::class,
        TernaryToBooleanOrFalseToBooleanAndRector::class,
        TernaryToElvisRector::class,
        TernaryToNullCoalescingRector::class,
        ThrowWithPreviousExceptionRector::class,
        UnnecessaryTernaryExpressionRector::class,
        WrapVariableVariableNameInCurlyBracesRector::class,
    ]);
