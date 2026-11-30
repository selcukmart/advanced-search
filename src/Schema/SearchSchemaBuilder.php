<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Schema;

use MartCode\AdvancedSearch\Exception\InvalidSchemaException;
use MartCode\AdvancedSearch\Tenant\JoinScope;
use MartCode\AdvancedSearch\Tenant\TenantScope;
use MartCode\AdvancedSearch\Type\SearchTypeInterface;
use MartCode\AdvancedSearch\Type\TypeRegistry;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Declares a schema through a chain of calls.
 *
 * A builder rather than an array because OptionsResolver blows up on an
 * unknown key and an array literal invites typos nobody checks. SearchSchemaFactory
 * still accepts arrays, for schemas whose fields come from the database.
 */
final class SearchSchemaBuilder
{
    private ?string $table = null;
    private string $alias = 't';
    private string $identifier = 'id';
    private ?TenantScope $tenantScope = null;

    /** @var array<string, array{type: SearchTypeInterface, options: array<string, mixed>}> */
    private array $fields = [];

    private JoinGraph $joins;
    private ?string $lastField = null;

    /** @var array<class-string<SearchTypeInterface>, OptionsResolver> */
    private array $resolvers = [];

    public function __construct(
        private readonly string $id,
        private readonly TypeRegistry $types,
    ) {
        $this->joins = new JoinGraph();
    }

    /**
     * The identifier is not decoration: COUNT(DISTINCT base.id) and the
     * fan-out GROUP BY both need to name it, and guessing it per query is how
     * a listing and its row count end up disagreeing.
     */
    public function from(string $table, string $alias = 't', string $identifier = 'id'): self
    {
        $this->table = $table;
        $this->alias = $alias;
        $this->identifier = $identifier;

        return $this;
    }

    /**
     * The schema's own tenant scope, for lists the configured rule does not fit (ADR 0003). It applies even when
     * global isolation is off, and joins then follow the base row unless declared JoinScope::boundByOn().
     */
    public function scope(TenantScope $scope): self
    {
        $this->tenantScope = $scope;

        return $this;
    }

    /**
     * @param class-string<SearchTypeInterface> $type
     * @param array<string, mixed>              $options
     */
    public function add(string $name, string $type, array $options = []): self
    {
        if (isset($this->fields[$name])) {
            throw InvalidSchemaException::duplicateField($name);
        }

        $instance = $this->types->get($type, $name);

        $this->fields[$name] = [
            'type' => $instance,
            'options' => $this->resolverFor($instance)->resolve($options),
        ];
        $this->lastField = $name;

        return $this;
    }

    public function join(
        string $table,
        string $alias,
        string $on,
        Cardinality $cardinality,
        ?string $dependsOn = null,
        ?string $name = null,
        JoinKind $kind = JoinKind::LEFT,
        ?JoinScope $scope = null,
    ): self {
        $this->joins->add(new JoinDefinition(
            name: $name ?? $table,
            table: $table,
            alias: $alias,
            condition: $on,
            cardinality: $cardinality,
            dependsOn: $dependsOn,
            kind: $kind,
            scope: $scope,
        ));

        return $this;
    }

    /**
     * Makes the field just added readable from a plain query parameter, for
     * deep links such as ?durum=1.
     *
     * Only declared parameters are read. The old engine translated a `__` in
     * any GET key into a `.` and fed the result straight into the WHERE
     * clause, so a column name could arrive from the client.
     */
    public function bindQueryParam(string $param): self
    {
        if ($this->lastField === null) {
            throw InvalidSchemaException::noFieldToBind('bindQueryParam');
        }

        $this->fields[$this->lastField]['options']['query_param'] = $param;

        return $this;
    }

    public function build(): SearchSchema
    {
        if ($this->table === null) {
            throw InvalidSchemaException::noBaseTable();
        }

        $this->joins->validate();

        $fields = [];
        foreach ($this->fields as $name => $spec) {
            foreach ($spec['options']['needsJoin'] as $join) {
                if (!$this->joins->has($join)) {
                    throw InvalidSchemaException::unknownJoin($name, $join);
                }
            }

            $fields[$name] = new SearchField($name, $spec['type'], $spec['options']);
        }

        return new SearchSchema($this->id, $this->table, $this->alias, $this->identifier, $fields, $this->joins, $this->tenantScope);
    }

    /** Resolvers are built once per type, not once per field. */
    private function resolverFor(SearchTypeInterface $type): OptionsResolver
    {
        return $this->resolvers[$type::class] ??= (static function () use ($type): OptionsResolver {
            $resolver = new OptionsResolver();
            $type->configureOptions($resolver);

            return $resolver;
        })();
    }
}
