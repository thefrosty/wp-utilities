<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\WpAdmin;

use TheFrosty\WpUtilities\Plugin\AbstractHookProvider;
use YahnisElsts\PluginUpdateChecker\v6\PucFactory;
use function array_intersect_key;
use function untrailingslashit;

/**
 * Class GitHubUpdateChecker
 * @package TheFrosty\WpUtilities\WpAdmin
 * @see \TheFrosty\WpUtilities\Tests\WpAdmin\GitHubUpdateCheckerTest
 */
class GitHubUpdateChecker extends AbstractHookProvider
{

    /**
     * The update checker's filter for where it looks for a new version: the latest release, then the latest tag, then
     * the default branch. It goes on to the next one when a release doesn't have the required asset.
     */
    private const string FILTER_STRATEGIES = 'vcs_update_detection_strategies';

    /**
     * GitHubUpdateChecker constructor.
     * @param string $repository The GitHub repository, `owner/name`.
     * @param string|null $token A GitHub token, for private repositories.
     * @param string|null $releaseAssetPattern A regular expression matching the name of the release asset to install,
     * for releases with more than one asset (e.g. `'/^my-plugin\.zip$/'`). Null accepts the first asset.
     * @param bool $requireReleaseAsset Whether to only offer releases that have the asset. Set it to false for plugins
     * that work without one: they get GitHub's archive of the source if a release doesn't have the asset. That archive
     * has no `vendor/` directory, and sites could also get it while a workflow is still building a new release's zip.
     */
    public function __construct(
        private readonly string $repository,
        private readonly ?string $token = null,
        private readonly ?string $releaseAssetPattern = null,
        private readonly bool $requireReleaseAsset = true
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

        if (!$this->requireReleaseAsset) {
            $api->enableReleaseAssets($this->releaseAssetPattern);

            return;
        }

        $api->enableReleaseAssets($this->releaseAssetPattern, $api::REQUIRE_RELEASE_ASSETS);
        $updateChecker->addFilter(
            self::FILTER_STRATEGIES,
            static fn(array $strategies): array => array_intersect_key(
                $strategies,
                [$api::STRATEGY_LATEST_RELEASE => true]
            )
        );
    }

    protected function buildUrl(): string
    {
        return esc_url(sprintf('https://github.com/%s/', untrailingslashit($this->repository)));
    }
}
