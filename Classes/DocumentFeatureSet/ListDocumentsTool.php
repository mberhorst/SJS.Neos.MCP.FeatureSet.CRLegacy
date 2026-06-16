<?php

declare(strict_types=1);

namespace SJS\Neos\MCP\FeatureSet\CRLegacy\DocumentFeatureSet;

use Neos\Flow\Annotations as Flow;
use Psr\Log\LoggerInterface;
use SJS\Flow\MCP\Domain\Connection\ServerContext;
use SJS\Flow\MCP\Domain\MCP\Tool;
use SJS\Flow\MCP\Domain\MCP\Tool\Annotations;
use SJS\Flow\MCP\Domain\MCP\Tool\Content;
use SJS\Flow\MCP\Domain\MCP\ToolConstructor;
use SJS\Flow\MCP\FeatureSet\FeatureSetInterface;
use SJS\Flow\MCP\JsonSchema\ObjectSchema;
use SJS\Flow\MCP\JsonSchema\StringSchema;
use SJS\Neos\MCP\FeatureSet\CRLegacy\Trait;

class ListDocumentsTool extends Tool implements ToolConstructor
{
    use Trait\ContentRepositoryTrait;

    #[Flow\Inject]
    protected LoggerInterface $logger;

    public function __construct(FeatureSetInterface $featureSet)
    {
        parent::__construct(
            featureSet: $featureSet,
            name: 'list_documents',
            description: 'Lists all documents of the site',
            inputSchema: new ObjectSchema(properties: [
                'nodeType' => new StringSchema(description: 'What NodeTypes should be filtered for', default: 'Neos.Neos:Document'),
                'workspace' => new StringSchema(description: "Workspace name. Defaults to 'live'."),
            ]),
            annotations: new Annotations(
                title: 'List Documents',
                readOnlyHint: true
            )
        );
    }

    /**
     * @param array<string,mixed> $input
     */
    public function run(ServerContext $serverContext, array $input): Content
    {
        $filterNodeTypeName = $input['nodeType'] ?? 'Neos.Neos:Document';
        $workspaceName = $input['workspace'] ?? 'live';

        $context = $this->createContext($workspaceName);
        $nodeTypeManager = $this->nodeTypeManager;

        $filterNodeType = $nodeTypeManager->getNodeType($filterNodeTypeName);
        if ($filterNodeType === null) {
            $this->logger->error("Unknown NodeType: {$filterNodeTypeName}");
            $filterNodeTypeName = 'Neos.Neos:Document';
        }

        $resources = [];
        $rootNode = $context->getRootNode();

        $this->collectDocuments($rootNode, $filterNodeTypeName, $resources);

        return Content::structuredWithFallback($resources);
    }

    /**
     * @param array<string, array<string, mixed>> $resources
     */
    private function collectDocuments(\Neos\ContentRepository\Domain\Model\NodeInterface $node, string $filterNodeTypeName, array &$resources): void
    {
        if ($node->getNodeType()->isOfType($filterNodeTypeName)) {
            $nodeIdentifier = $node->getIdentifier();
            $resources[$nodeIdentifier] = [
                'nodeIdentifier' => $nodeIdentifier,
                'title' => $node->getProperty('title') ?? '',
                'uriPathSegment' => $node->getProperty('uriPathSegment'),
                'nodeName' => $node->getName(),
                'path' => $node->getPath(),
                'nodeAddress' => $this->buildNodeAddress($node),
                'nodeTypeName' => $node->getNodeType()->getName(),
            ];
        }

        foreach ($node->getChildNodes() as $childNode) {
            $this->collectDocuments($childNode, $filterNodeTypeName, $resources);
        }
    }
}
