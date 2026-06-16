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

class MoveContentTool extends Tool implements ToolConstructor
{
    use Trait\ContentRepositoryTrait;

    public function __construct(FeatureSetInterface $featureSet)
    {
        parent::__construct(
            name: 'move_content',
            description: 'Moves a content node to a different position or parent',
            inputSchema: new ObjectSchema(properties: [
                'node_address' => (new ObjectSchema(
                    description: 'The node address of the node to move',
                    properties: [
                        'nodeIdentifier' => new StringSchema(),
                        'workspaceName' => new StringSchema(),
                        'dimensions' => new ObjectSchema(),
                        'path' => new StringSchema(),
                    ]
                ))->required(),
                'target_parent' => (new ObjectSchema(
                    description: 'The node address of the target parent',
                    properties: [
                        'nodeIdentifier' => new StringSchema(),
                        'workspaceName' => new StringSchema(),
                        'dimensions' => new ObjectSchema(),
                        'path' => new StringSchema(),
                    ]
                ))->required(),
            ]),
            annotations: new Annotations(
                title: 'Move Content'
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
        $targetParentAddress = $this->retrieveNodeAddress($input, 'target_parent');

        $node = $this->getNodeByAddress($nodeAddress);
        $workspaceName = $this->workspaceFromNodeAddress($nodeAddress);
        $this->validateWorkspaceName($workspaceName);

        $targetParent = $this->getNodeByAddress($targetParentAddress);

        $node->moveInto($targetParent);

        return Content::structuredWithFallback([
            'status' => 'success',
            'nodeAddress' => $this->buildNodeAddress($node),
        ]);
    }
}
