<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Schema;

use MartCode\AdvancedSearch\Exception\InvalidSchemaException;
use Psr\Container\ContainerInterface;

/**
 * Resolves a schema class to its built schema, building each at most once per
 * request. Schemas are services, so choice lists may depend on the tenant.
 */
final class SearchSchemaRegistry
{
    /** @var array<string, SearchSchema> */
    private array $built = [];

    public function __construct(
        private readonly ContainerInterface $schemas,
        private readonly SearchSchemaFactory $factory,
    ) {
    }

    /**
     * @param class-string<SearchSchemaInterface> $id
     */
    public function get(string $id): SearchSchema
    {
        if (isset($this->built[$id])) {
            return $this->built[$id];
        }

        if (!$this->schemas->has($id)) {
            throw new InvalidSchemaException(sprintf(
                'Search schema "%s" is not registered. Implement %s and tag the service '
                . 'martcode_advanced_search.schema.',
                $id,
                SearchSchemaInterface::class
            ));
        }

        $schema = $this->schemas->get($id);
        \assert($schema instanceof SearchSchemaInterface);

        return $this->built[$id] = $this->factory->create($id, $schema);
    }
}
