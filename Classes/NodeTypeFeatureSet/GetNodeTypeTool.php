<?php

declare(strict_types=1);

namespace SJS\Neos\MCP\FeatureSet\CRLegacy\NodeTypeFeatureSet;

use SJS\Flow\MCP\Domain\Connection\ServerContext;
use SJS\Flow\MCP\Domain\MCP\Tool;
use SJS\Flow\MCP\Domain\MCP\Tool\Annotations;
use SJS\Flow\MCP\Domain\MCP\Tool\Content;
use SJS\Flow\MCP\Domain\MCP\ToolConstructor;
use SJS\Flow\MCP\FeatureSet\FeatureSetInterface;
use SJS\Flow\MCP\JsonSchema\ObjectSchema;
use SJS\Flow\MCP\JsonSchema\StringSchema;
use SJS\Neos\MCP\FeatureSet\CRLegacy\Trait;

class GetNodeTypeTool extends Tool implements ToolConstructor
{
    use Trait\ContentRepositoryTrait;

    public function __construct(FeatureSetInterface $featureSet)
    {
        parent::__construct(
            name: 'get_node_type',
            description: 'Returns full configuration for a specific NodeType',
            inputSchema: new ObjectSchema(properties: [
                'name' => (new StringSchema(description: 'The NodeType name, e.g. Neos.Demo:Content.Text'))->required(),
            ]),
            annotations: new Annotations(
                title: 'Get Node Type',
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
        $nodeTypeName = $input['name'] ?? '';
        if ($nodeTypeName === '') {
            throw new \InvalidArgumentException('name is required');
        }

        $nodeType = $this->nodeTypeManager->getNodeType($nodeTypeName);
        if ($nodeType === null) {
            throw new \InvalidArgumentException("Could not find NodeType '{$nodeTypeName}'");
        }

        $fullConfig = $nodeType->getFullConfiguration();

        return Content::structuredWithFallback($fullConfig);
    }
}
