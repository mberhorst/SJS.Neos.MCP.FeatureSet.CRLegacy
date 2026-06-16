<?php

declare(strict_types=1);

namespace SJS\Neos\MCP\FeatureSet\CRLegacy\ContentFeatureSet;

use SJS\Flow\MCP\Domain\Connection\ServerContext;
use SJS\Flow\MCP\Domain\MCP\Tool;
use SJS\Flow\MCP\Domain\MCP\Tool\Annotations;
use SJS\Flow\MCP\Domain\MCP\Tool\Content;
use SJS\Flow\MCP\Domain\MCP\ToolConstructor;
use SJS\Flow\MCP\FeatureSet\FeatureSetInterface;
use SJS\Flow\MCP\JsonSchema\ObjectSchema;
use SJS\Flow\MCP\JsonSchema\StringSchema;
use SJS\Neos\MCP\FeatureSet\CRLegacy\Trait;

class GetNodeInfoTool extends Tool implements ToolConstructor
{
    use Trait\ContentRepositoryTrait;

    public function __construct(FeatureSetInterface $featureSet)
    {
        parent::__construct(
            name: 'get_node_info',
            description: 'Returns comprehensive information about a node: properties, node type details, child nodes, and references. Use this to understand the full picture of a node.',
            inputSchema: new ObjectSchema(properties: [
                'node_address' => (new ObjectSchema(
                    description: 'The node address of the node to inspect',
                    properties: [
                        'nodeIdentifier' => new StringSchema(),
                        'workspaceName' => new StringSchema(),
                        'dimensions' => new ObjectSchema(),
                        'path' => new StringSchema(),
                    ]
                ))->required(),
            ]),
            annotations: new Annotations(
                title: 'Get Node Info',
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
        $nodeAddress = $this->retrieveNodeAddress($input);
        $node = $this->getNodeByAddress($nodeAddress);
        $nodeType = $node->getNodeType();

        $classification = [
            'isDocument' => $nodeType->isOfType('Neos.Neos:Document'),
            'isContentCollection' => $nodeType->isOfType('Neos.Neos:ContentCollection'),
            'isContent' => $nodeType->isOfType('Neos.Neos:Content'),
        ];

        $properties = [];
        foreach ($node->getProperties() as $key => $value) {
            if ($value instanceof \DateTimeInterface) {
                $properties[$key] = $value->format(\DateTimeInterface::ATOM);
            } elseif (\is_object($value)) {
                $properties[$key] = '(object)';
            } else {
                $properties[$key] = $value;
            }
        }

        // Collect property types from NodeType
        $propertyTypes = [];
        foreach ($nodeType->getProperties() as $propName => $propConfig) {
            $propertyTypes[$propName] = $propConfig['type'] ?? 'string';
        }

        // Named child nodes
        $namedChildNodes = [];
        foreach ($node->getChildNodes() as $childNode) {
            $name = $childNode->getName() ?? $childNode->getIdentifier();
            $namedChildNodes[$name] = [
                'nodeAddress' => $this->buildNodeAddress($childNode),
                'nodeTypeName' => $childNode->getNodeType()->getName(),
                'name' => $childNode->getName(),
                'childCount' => \count($childNode->getChildNodes()),
            ];
        }

        $result = [
            'nodeIdentifier' => $node->getIdentifier(),
            'nodeTypeName' => $nodeType->getName(),
            'classification' => $classification,
            'workspaceName' => $node->getWorkspace()?->getName() ?? 'live',
            'name' => $node->getName(),
            'path' => $node->getPath(),
            'dimensions' => $node->getContext()->getDimensions(),
            'properties' => $properties,
            'propertyTypes' => $propertyTypes,
            'namedChildNodes' => $namedChildNodes,
        ];

        return Content::structuredWithFallback($result);
    }
}
