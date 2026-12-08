<?php

declare(strict_types=1);

use PLUS\GrumPHPConfig\RectorSettings;
use Rector\CodingStyle\Rector\ClassMethod\MakeInheritedMethodVisibilitySameAsParentRector;
use Rector\DeadCode\Rector\Cast\RecastingRemovalRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveUnusedPublicMethodParameterRector;
use Ssch\TYPO3Rector\CodeQuality\General\GeneralUtilityMakeInstanceToConstructorPropertyRector;

return RectorSettings::apply()
    ->withSkip([
        /**
         * rector should not touch these files
         */
        RemoveUnusedPublicMethodParameterRector::class,
        MakeInheritedMethodVisibilitySameAsParentRector::class => [
            __DIR__ . '/Classes/ServiceProvider.php',
        ],
        RecastingRemovalRector::class => [
            __DIR__ . '/Classes/SqlLogging/LoggingConnection.php',
        ],
        GeneralUtilityMakeInstanceToConstructorPropertyRector::class => [
            __DIR__ . '/Classes/Utility/TimingUtility.php',
        ],
    ]);
