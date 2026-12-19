<?php

declare(strict_types=1);

namespace Laraplate\ERP\Console;

use Laraplate\Core\Console\AbstractImportCommand;
use Laraplate\Core\Import\Support\BulkImportRunner;
use Laraplate\ERP\Import\Support\ErpBulkImporterResolver;
use Laraplate\ERP\Import\Support\SiblingImportersDiscovery;
use Override;

final class ImportCommand extends AbstractImportCommand
{
    #[Override]
    protected $name = 'erp:import';

    #[Override]
    protected $description = 'Run a bulk ERP import through an external importer plugin <fg=yellow>(💼 Laraplate\ERP)</fg=yellow>';

    public function __construct(
        BulkImportRunner $runner,
        ErpBulkImporterResolver $resolver,
        SiblingImportersDiscovery $discovery,
    ) {
        parent::__construct($runner, $resolver, $discovery);
    }
}
