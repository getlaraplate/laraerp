<?php

declare(strict_types=1);

namespace Laraplate\ERP\Import\Support;

use Laraplate\Core\Import\Contracts\ImportPluginDiscoveryInterface;
use Laraplate\Core\Import\Support\FilesystemImportPluginDiscovery;
use Laraplate\ERP\Import\Contracts\BulkImporterInterface;

final readonly class SiblingImportersDiscovery implements ImportPluginDiscoveryInterface
{
    private FilesystemImportPluginDiscovery $discovery;

    public function __construct(?string $root_override = null)
    {
        $this->discovery = new FilesystemImportPluginDiscovery(
            label: 'laraplate-importers',
            defaultRoot: $root_override ?? base_path('../laraplate-importers'),
            contract: BulkImporterInterface::class,
        );
    }

    public function label(): string
    {
        return $this->discovery->label();
    }

    public function root(): ?string
    {
        return $this->discovery->root();
    }

    public function autoloadPath(?string $root = null): ?string
    {
        return $this->discovery->autoloadPath($root);
    }

    public function discoverImplementations(?string $root = null): array
    {
        return $this->discovery->discoverImplementations($root);
    }
}
