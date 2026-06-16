<?php

declare(strict_types=1);

namespace SJS\Neos\MCP\FeatureSet\CRLegacy\Trait;

use Neos\ContentRepository\Domain\Model\NodeInterface;
use Neos\ContentRepository\Domain\Model\NodeType;
use Neos\ContentRepository\Domain\Service\ContextFactoryInterface;
use Neos\ContentRepository\Domain\Service\NodeTypeManager;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\Security\Context as SecurityContext;
use SJS\Flow\MCP\Domain\Connection\ServerContext;
use Neos\Neos\Domain\Service\UserService as NeosUserService;

trait ContentRepositoryTrait
{
    #[Flow\Inject]
    protected ContextFactoryInterface $contextFactory;

    #[Flow\Inject]
    protected NodeTypeManager $nodeTypeManager;

    #[Flow\Inject]
    protected SecurityContext $securityContext;

    #[Flow\Inject]
    protected NeosUserService $neosUserService;

    /**
     * Build a CR context for the given workspace and dimensions.
     *
     * @param array<string,array<string>> $dimensions
     */
    protected function createContext(string $workspaceName, array $dimensions = []): \Neos\ContentRepository\Domain\Service\Context
    {
        $contextProperties = [
            'workspaceName' => $workspaceName,
            'invisibleContentShown' => true,
            'removedContentShown' => false,
        ];

        if ($dimensions !== []) {
            $contextProperties['dimensions'] = $dimensions;
        }

        return $this->contextFactory->create($contextProperties);
    }

    /**
     * Get the current user's personal workspace name.
     */
    protected function getUserWorkspaceName(): string
    {
        $account = $this->securityContext->getAccount();
        if ($account === null) {
            return 'live';
        }
        return 'user-' . $account->getAccountIdentifier();
    }

    /**
     * Validate that the workspace is not live (for write operations).
     */
    protected function validateWorkspaceName(string $workspaceName): void
    {
        if ($workspaceName === 'live') {
            throw new \InvalidArgumentException('Updating nodes on Live workspace is currently disabled.');
        }
    }

    /**
     * Resolve workspace from input, falling back to user's personal workspace.
     *
     * @param array<string,mixed> $input
     */
    protected function resolveWorkspaceName(array $input): string
    {
        if (isset($input['workspace']) && \is_string($input['workspace']) && $input['workspace'] !== '') {
            return $input['workspace'];
        }
        return $this->getUserWorkspaceName();
    }

    /**
     * Get dimensions from a node address array.
     *
     * @param array<string,mixed> $nodeAddress
     * @return array<string,array<string>>
     */
    protected function dimensionsFromNodeAddress(array $nodeAddress): array
    {
        return $nodeAddress['dimensions'] ?? [];
    }

    /**
     * Get workspace name from a node address array.
     */
    protected function workspaceFromNodeAddress(array $nodeAddress): string
    {
        return $nodeAddress['workspaceName'] ?? 'live';
    }

    /**
     * Retrieve and parse a node address from input.
     *
     * @param array<string,mixed> $input
     * @return array{nodeIdentifier: string, workspaceName: string, dimensions: array<string,array<string>>, path?: string}
     */
    protected function retrieveNodeAddress(array $input, string $key = 'node_address'): array
    {
        $nodeAddress = $input[$key] ?? [];
        if (!\is_array($nodeAddress)) {
            throw new \InvalidArgumentException("{$key} must be an array");
        }
        if (!isset($nodeAddress['nodeIdentifier']) && !isset($nodeAddress['path'])) {
            throw new \InvalidArgumentException("{$key} must contain 'nodeIdentifier' or 'path'");
        }
        return $nodeAddress;
    }

    /**
     * Get a node from a node address array.
     */
    protected function getNodeByAddress(array $nodeAddress): NodeInterface
    {
        $workspaceName = $this->workspaceFromNodeAddress($nodeAddress);
        $dimensions = $this->dimensionsFromNodeAddress($nodeAddress);
        $context = $this->createContext($workspaceName, $dimensions);

        if (isset($nodeAddress['nodeIdentifier'])) {
            $node = $context->getNodeByIdentifier($nodeAddress['nodeIdentifier']);
            if ($node === null) {
                throw new \InvalidArgumentException("Could not find node with identifier: {$nodeAddress['nodeIdentifier']}");
            }
            return $node;
        }

        if (isset($nodeAddress['path'])) {
            $node = $context->getNode($nodeAddress['path']);
            if ($node === null) {
                throw new \InvalidArgumentException("Could not find node at path: {$nodeAddress['path']}");
            }
            return $node;
        }

        throw new \InvalidArgumentException("Node address must contain 'nodeIdentifier' or 'path'");
    }

    /**
     * Build a node address array from a NodeInterface.
     *
     * @return array<string,mixed>
     */
    protected function buildNodeAddress(NodeInterface $node): array
    {
        return [
            'nodeIdentifier' => $node->getIdentifier(),
            'workspaceName' => $node->getWorkspace()?->getName() ?? 'live',
            'dimensions' => $node->getContext()->getDimensions(),
            'path' => $node->getPath(),
            'nodeTypeName' => $node->getNodeType()->getName(),
        ];
    }

    /**
     * Get the NodeType of a node and verify it exists.
     */
    protected function getNodeType(NodeInterface $node): NodeType
    {
        return $node->getNodeType();
    }
}
