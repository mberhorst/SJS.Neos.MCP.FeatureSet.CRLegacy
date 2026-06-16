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

class RemoveContentTool extends Tool implements ToolConstructor
{
    use Trait\ContentRepositoryTrait;

    public function __construct(FeatureSetInterface $featureSet)
    {
        parent::__construct(
            name: 'remove_content',
            description: 'Removes a content node',
            inputSchema: new ObjectSchema(properties: [
                'node_address' => (new ObjectSchema(
                    description: 'The node address of the node to remove',
                    properties: [
                        'nodeIdentifier' => new StringSchema(),
                        'workspaceName' => new StringSchema(),
                        'dimensions' => new ObjectSchema(),
                        'path' => new StringSchema(),
                    ]
                ))->required(),
            ]),
            annotations: new Annotations(
                title: 'Remove Content',
                destructiveHint: true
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
        $workspaceName = $this->workspaceFromNodeAddress($nodeAddress);
        $this->validateWorkspaceName($workspaceName);

        $nodeIdentifier = $node->getIdentifier();
        $node->remove();

        return Content::structuredWithFallback([
            'status' => 'success',
            'removedNodeIdentifier' => $nodeIdentifier,
        ]);
    }
}
