<?php

declare(strict_types=1);

namespace SJS\Neos\MCP\FeatureSet\CRLegacy\NodeTypeFeatureSet;

use Neos\Flow\Annotations as Flow;
use SJS\Flow\MCP\Domain\Connection\ServerContext;
use SJS\Flow\MCP\Domain\MCP\Tool;
use SJS\Flow\MCP\Domain\MCP\Tool\Annotations;
use SJS\Flow\MCP\Domain\MCP\Tool\Content;
use SJS\Flow\MCP\Domain\MCP\ToolConstructor;
use SJS\Flow\MCP\FeatureSet\FeatureSetInterface;
use SJS\Flow\MCP\JsonSchema\ObjectSchema;
use SJS\Neos\MCP\FeatureSet\CRLegacy\Trait;

class ListNodeTypesTool extends Tool implements ToolConstructor
{
    use Trait\ContentRepositoryTrait;

    public function __construct(FeatureSetInterface $featureSet)
    {
        parent::__construct(
            name: 'list_node_types',
            description: 'Lists all available NodeTypes',
            inputSchema: new ObjectSchema(),
            annotations: new Annotations(
                title: 'List Node Types',
                readOnlyHint: true
            ),
            featureSet: $featureSet
        );
    }

    /**
     * @param array<string,mixed> $input
     */
    public function run(ServerContext $serverContext, array $input): Content
    {
        $nodeTypeManager = $this->nodeTypeManager;

        $nodeTypes = [];
        foreach ($nodeTypeManager->getNodeTypes(true) as $nodeType) {
            $name = $nodeType->getName();
            $nodeTypes[$name] = [
                'name' => $name,
                'label' => $nodeType->getLabel(),
                'abstract' => $nodeType->isAbstract(),
                'final' => $nodeType->isFinal(),
                'description' => $nodeType->getConfiguration('description') ?? '',
                'superTypes' => \array_map(fn($st) => $st->getName(), $nodeType->getDeclaredSuperTypes()),
            ];
        }

        return Content::structuredWithFallback($nodeTypes);
    }
}
