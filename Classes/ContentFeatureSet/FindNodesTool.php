<?php

declare(strict_types=1);

namespace SJS\Neos\MCP\FeatureSet\CRLegacy\ContentFeatureSet;

use Neos\ContentRepository\Domain\Model\NodeInterface;
use Neos\Flow\Annotations as Flow;
use Psr\Log\LoggerInterface;
use SJS\Flow\MCP\Domain\Connection\ServerContext;
use SJS\Flow\MCP\Domain\MCP\Tool;
use SJS\Flow\MCP\Domain\MCP\Tool\Annotations;
use SJS\Flow\MCP\Domain\MCP\Tool\Content;
use SJS\Flow\MCP\Domain\MCP\ToolConstructor;
use SJS\Flow\MCP\FeatureSet\FeatureSetInterface;
use SJS\Flow\MCP\JsonSchema\IntegerSchema;
use SJS\Flow\MCP\JsonSchema\ObjectSchema;
use SJS\Flow\MCP\JsonSchema\StringSchema;
use SJS\Neos\MCP\FeatureSet\CRLegacy\Trait;

class FindNodesTool extends Tool implements ToolConstructor
{
    use Trait\ContentRepositoryTrait;

    #[Flow\Inject]
    protected LoggerInterface $logger;

    public function __construct(FeatureSetInterface $featureSet)
    {
        parent::__construct(
            name: 'find_nodes',
            description: 'Searches across the site for nodes matching type, property values, or full-text. Returns lightweight summaries including node addresses for follow-up calls.',
            inputSchema: new ObjectSchema(properties: [
                'nodeType' => new StringSchema(description: 'Filter by NodeType, e.g. Neos.Demo:Content.Text'),
                'searchTerm' => new StringSchema(description: 'Search term to match against text properties of nodes'),
                'propertyFilters' => new ObjectSchema(
                    description: 'Key/value pairs for exact property matching, e.g. {"title": "Welcome"}'
                ),
                'scope' => new ObjectSchema(
                    description: 'Node address to limit search to a specific node and its children.',
                    properties: [
                        'nodeIdentifier' => new StringSchema(),
                        'workspaceName' => new StringSchema(),
                        'dimensions' => new ObjectSchema(),
                        'path' => new StringSchema(),
                    ]
                ),
                'workspace' => new StringSchema(description: "Workspace name. Defaults to user's personal workspace."),
                'limit' => new IntegerSchema(description: 'Maximum number of results to return', default: 50),
            ]),
            annotations: new Annotations(
                title: 'Find Nodes',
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
        $searchTerm = $input['searchTerm'] ?? null;
        $propertyFilters = $input['propertyFilters'] ?? null;
        $nodeTypeFilter = $input['nodeType'] ?? null;

        if ($searchTerm === null && $propertyFilters === null && $nodeTypeFilter === null) {
            throw new \InvalidArgumentException('Provide at least one search criterion: searchTerm, propertyFilters, or nodeType');
        }

        $limit = \max(1, $input['limit'] ?? 50);
        $workspaceName = $this->resolveWorkspaceName($input);

        $scopeAddress = $input['scope'] ?? null;
        if ($scopeAddress !== null) {
            $dimensions = $this->dimensionsFromNodeAddress($scopeAddress);
        } else {
            $dimensions = [];
        }

        $context = $this->createContext($workspaceName, $dimensions);
        $rootNode = $context->getRootNode();

        $results = [];
        $this->walkNodeTree($rootNode, $results, $nodeTypeFilter, $searchTerm, $propertyFilters, $limit);

        return Content::structuredWithFallback($results);
    }

    /**
     * @param array<int, array<string, mixed>> $results
     * @param array<string, string>|null $propertyFilters
     */
    private function walkNodeTree(
        NodeInterface $node,
        array &$results,
        ?string $nodeTypeFilter,
        ?string $searchTerm,
        ?array $propertyFilters,
        int $limit
    ): void {
        if (\count($results) >= $limit) {
            return;
        }

        $matchedProperty = $this->checkNodeMatch($node, $nodeTypeFilter, $searchTerm, $propertyFilters);
        if ($matchedProperty !== null) {
            $results[] = $this->buildResult($node, $matchedProperty);
        }

        foreach ($node->getChildNodes() as $childNode) {
            if (\count($results) >= $limit) {
                break;
            }
            $this->walkNodeTree($childNode, $results, $nodeTypeFilter, $searchTerm, $propertyFilters, $limit);
        }
    }

    /**
     * @param array<string, string>|null $propertyFilters
     */
    private function checkNodeMatch(
        NodeInterface $node,
        ?string $nodeTypeFilter,
        ?string $searchTerm,
        ?array $propertyFilters
    ): ?string {
        $matchedProperty = null;

        if ($nodeTypeFilter !== null) {
            if (!$node->getNodeType()->isOfType($nodeTypeFilter)) {
                return null;
            }
        }

        if ($propertyFilters !== null) {
            foreach ($propertyFilters as $key => $value) {
                if ($node->getProperty($key) !== $value) {
                    return null;
                }
            }
        }

        if ($searchTerm !== null) {
            $lowerSearchTerm = \mb_strtolower($searchTerm);
            foreach ($node->getProperties() as $propertyName => $propertyValue) {
                if (\is_string($propertyValue) && \str_contains(\mb_strtolower($propertyValue), $lowerSearchTerm)) {
                    $matchedProperty = $propertyName;
                    break;
                }
            }
            if ($matchedProperty === null) {
                return null;
            }
        }

        return $matchedProperty ?? 'matched';
    }

    /**
     * @return array<string, mixed>
     */
    private function buildResult(NodeInterface $node, ?string $matchedProperty): array
    {
        $nodeType = $node->getNodeType();
        $title = $node->getProperty('title');
        if (empty($title)) {
            $title = $node->getProperty('headline');
        }
        if (empty($title)) {
            $title = $node->getProperty('header');
        }

        return [
            'nodeAddress' => $this->buildNodeAddress($node),
            'nodeTypeName' => $nodeType->getName(),
            'name' => $node->getName() ?? '',
            'title' => $title,
            'isDocument' => $nodeType->isOfType('Neos.Neos:Document'),
            'isContentCollection' => $nodeType->isOfType('Neos.Neos:ContentCollection'),
            'isContent' => $nodeType->isOfType('Neos.Neos:Content'),
            'matchedProperty' => $matchedProperty,
        ];
    }
}
