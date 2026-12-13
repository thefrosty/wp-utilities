<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\WpAdmin;

use TheFrosty\WpUtilities\Plugin\AbstractHookProvider;
use YahnisElsts\PluginUpdateChecker\v6\PucFactory;
use function untrailingslashit;

/**
 * Class GitHubUpdateChecker
 * @package TheFrosty\WpUtilities\WpAdmin
 * @see \TheFrosty\WpUtilities\Tests\WpAdmin\GitHubUpdateCheckerTest
 */
class GitHubUpdateChecker extends AbstractHookProvider
{

    /**
     * GitHubUpdateChecker constructor.
     * @param string $repository The GitHub repository, `owner/name`.
     * @param string|null $token A GitHub token, for private repositories.
     * @param string|null $releaseAssetPattern A regular expression matching the name of the release asset to install,
     * for releases with more than one asset (e.g. `'/^my-plugin\.zip$/'`). Null accepts the first asset.
     */
    public function __construct(
        private readonly string $repository,
        private readonly ?string $token = null,
        private readonly ?string $releaseAssetPattern = null
    ) {
    }

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $updateChecker = PucFactory::buildUpdateChecker(
            $this->buildUrl(),
            $this->getPlugin()->getFile(),
            $this->getPlugin()->getSlug()
        );

        if ($this->token) {
            $updateChecker->setAuthentication($this->token);
        }

        /** @var \YahnisElsts\PluginUpdateChecker\v6p0\Vcs\GitLabApi $api */
        $api = $updateChecker->getVcsApi();
        $api->enableReleaseAssets($this->releaseAssetPattern);
    }

    protected function buildUrl(): string
    {
        return esc_url(sprintf('https://github.com/%s/', untrailingslashit($this->repository)));
    }
}
