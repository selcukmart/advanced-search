<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Http;

use MartCode\AdvancedSearch\Http\Attribute\FromSearch;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\HttpFoundation\Request;

/**
 * Lets a controller declare its search in the signature:
 *
 *     public function index(#[FromSearch(DuplicateSearchSchema::class)] Search $search)
 *
 * Convenience only. Injecting the factory and calling create() is the same
 * thing written out, and both name the schema in code.
 */
final class SearchValueResolver implements ValueResolverInterface
{
    public function __construct(private readonly SearchFactory $factory)
    {
    }

    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        if ($argument->getType() !== Search::class) {
            return [];
        }

        $attribute = $argument->getAttributes(FromSearch::class, ArgumentMetadata::IS_INSTANCEOF)[0] ?? null;

        if (!$attribute instanceof FromSearch) {
            return [];
        }

        return [$this->factory->create($attribute->schema, $request)];
    }
}
