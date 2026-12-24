<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Tests\WpAdmin;

use Closure;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use ReflectionMethod;
use ReflectionProperty;
use TheFrosty\WpUtilities\Plugin\PluginInterface;
use TheFrosty\WpUtilities\Tests\Plugin\Framework\TestCase;
use TheFrosty\WpUtilities\WpAdmin\GitHubUpdateChecker;
use WP_Hook;
use YahnisElsts\PluginUpdateChecker\v6p0\Vcs\GitHubApi;
use YahnisElsts\PluginUpdateChecker\v6p0\Vcs\PluginUpdateChecker;
use function plugin_basename;
use function wp_normalize_path;

/**
 * Class GitHubUpdateCheckerTest
 * @package TheFrosty\WpUtilities\Tests\WpAdmin
 */
#[CoversClass(GitHubUpdateChecker::class)]
#[Group('wp-admin')]
class GitHubUpdateCheckerTest extends TestCase
{
    private const string SOURCE_URL = 'https://api.github.com/repos/thefrosty/wp-utilities/zipball/' . self::VERSION;

    private const string VERSION = '99.0.0';

    private ?Closure $gitHub = null;

    /** @var list<string> */
    private array $slugs = [];

    protected function tearDown(): void
    {
        foreach ($this->slugs as $slug) {
            $updateChecker = $this->findUpdateChecker($slug);
            if ($updateChecker instanceof PluginUpdateChecker) {
                $this->removeUpdateChecker($updateChecker);
            }
        }

        if ($this->gitHub !== null) {
            remove_filter('pre_http_request', $this->gitHub);
        }

        $this->gitHub = null;
        $this->slugs = [];
        parent::tearDown();
    }

    public function testAddHooksRegistersGitHubCheckerWithoutToken(): void
    {
        $slug = 'wp-utilities';
        $repository = 'thefrosty/wp-utilities';
        $updateChecker = $this->register(new GitHubUpdateChecker($repository), $slug);

        $this->assertSame('https://github.com/' . $repository . '/', $updateChecker->metadataUrl);
        $this->assertSame($slug, $updateChecker->slug);
        $this->assertSame(wp_normalize_path($this->pluginFile($slug)), $updateChecker->pluginAbsolutePath);
        $this->assertSame(plugin_basename($this->pluginFile($slug)), $updateChecker->pluginFile);
        $this->assertGitHubApi($updateChecker, false);
    }

    public function testAddHooksSkipsAuthenticationWhenTokenIsEmpty(): void
    {
        $updateChecker = $this->register(
            new GitHubUpdateChecker('thefrosty/wp-utilities///', ''),
            'wp-utilities-empty-token'
        );

        $this->assertSame('https://github.com/thefrosty/wp-utilities/', $updateChecker->metadataUrl);
        $this->assertGitHubApi($updateChecker, false);
    }

    public function testAddHooksSetsAuthenticationWhenTokenIsPresent(): void
    {
        $token = 'ghp_test_token';
        $updateChecker = $this->register(
            new GitHubUpdateChecker('thefrosty/private-plugin/', $token),
            'private-plugin'
        );

        $this->assertSame('https://github.com/thefrosty/private-plugin/', $updateChecker->metadataUrl);
        $this->assertSame('private-plugin', $updateChecker->slug);
        $api = $this->assertGitHubApi($updateChecker, true);
        $this->assertSame($token, new ReflectionProperty(GitHubApi::class, 'accessToken')->getValue($api));
    }

    public function testAddHooksFiltersReleaseAssetsByPattern(): void
    {
        $pattern = '/^wp-utilities\.zip$/';
        $updateChecker = $this->register(
            new GitHubUpdateChecker('thefrosty/wp-utilities', null, $pattern),
            'wp-utilities-asset-pattern'
        );

        $api = $this->assertGitHubApi($updateChecker, false);
        $this->assertSame($pattern, new ReflectionProperty(GitHubApi::class, 'assetFilterRegex')->getValue($api));
    }

    public function testAddHooksAcceptsAnyReleaseAssetWithoutPattern(): void
    {
        $updateChecker = $this->register(new GitHubUpdateChecker('thefrosty/wp-utilities'), 'wp-utilities-any-asset');

        $api = $this->assertGitHubApi($updateChecker, false);
        $this->assertNull(new ReflectionProperty(GitHubApi::class, 'assetFilterRegex')->getValue($api));
    }

    public function testOffersSourceArchiveWithoutReleaseAssetByDefault(): void
    {
        $this->mockGitHub([]);
        $updateChecker = $this->register(new GitHubUpdateChecker('thefrosty/wp-utilities'), 'wp-utilities-prefer');

        $this->assertSame(self::SOURCE_URL, $updateChecker->requestUpdate()?->download_url);
    }

    public function testRequiredReleaseAssetNeverOffersSourceArchive(): void
    {
        $this->mockGitHub([]);
        $updateChecker = $this->register(
            new GitHubUpdateChecker('thefrosty/wp-utilities', requireReleaseAsset: true),
            'wp-utilities-require'
        );

        $this->assertNull($updateChecker->requestUpdate());
    }

    public function testRequiredReleaseAssetHasToMatchPattern(): void
    {
        $this->mockGitHub([$this->createAsset('notes.zip')]);
        $updateChecker = $this->register(
            new GitHubUpdateChecker('thefrosty/wp-utilities', null, '/^wp-utilities\.zip$/', true),
            'wp-utilities-require-pattern'
        );

        $this->assertNull($updateChecker->requestUpdate());
    }

    public function testRequiredReleaseAssetIsOffered(): void
    {
        $asset = $this->createAsset('wp-utilities.zip');
        $this->mockGitHub([$this->createAsset('notes.zip'), $asset]);
        $updateChecker = $this->register(
            new GitHubUpdateChecker('thefrosty/wp-utilities', null, '/^wp-utilities\.zip$/', true),
            'wp-utilities-require-asset'
        );
        $update = $updateChecker->requestUpdate();

        $this->assertSame(self::VERSION, $update?->version);
        $this->assertSame($asset['browser_download_url'], $update->download_url);
    }

    public function testBuildUrlStripsTrailingSlashes(): void
    {
        $checker = new GitHubUpdateChecker('thefrosty/wp-utilities///');
        $method = new ReflectionMethod(GitHubUpdateChecker::class, 'buildUrl');

        $this->assertSame('https://github.com/thefrosty/wp-utilities/', $method->invoke($checker));
    }

    private function register(GitHubUpdateChecker $checker, string $slug): PluginUpdateChecker
    {
        $this->slugs[] = $slug;
        $pluginFile = $this->pluginFile($slug);
        $plugin = $this->createStub(PluginInterface::class);
        $plugin->method('getFile')->willReturn($pluginFile);
        $plugin->method('getSlug')->willReturn($slug);
        $checker->setPlugin($plugin);
        $checker->addHooks();

        $updateChecker = $this->findUpdateChecker($slug);
        if (!$updateChecker instanceof PluginUpdateChecker) {
            $this->fail(sprintf('No GitHub update checker was registered for "%s".', $slug));
        }

        return $updateChecker;
    }

    /**
     * Answer the update checker's requests with a release, and its tag, that has these assets.
     * @param array<int, array<string, int|string>> $assets
     */
    private function mockGitHub(array $assets): void
    {
        $tag = ['name' => self::VERSION, 'zipball_url' => self::SOURCE_URL];
        $release = [
            'tag_name' => self::VERSION,
            'zipball_url' => self::SOURCE_URL,
            'created_at' => '2026-12-24T00:00:00Z',
            'assets' => $assets,
        ];

        $this->gitHub = static function (mixed $response, array $args, string $url) use ($release, $tag): array {
            $body = match (true) {
                str_ends_with($url, '/releases/latest') => $release,
                str_ends_with($url, '/tags') => [$tag],
                default => null,
            };

            return [
                'headers' => [],
                'body' => (string)wp_json_encode($body),
                'response' => ['code' => $body === null ? 404 : 200, 'message' => ''],
                'cookies' => [],
                'filename' => null,
            ];
        };
        add_filter('pre_http_request', $this->gitHub, 10, 3);
    }

    /**
     * @return array<string, int|string>
     */
    private function createAsset(string $name): array
    {
        return [
            'name' => $name,
            'url' => 'https://api.github.com/repos/thefrosty/wp-utilities/releases/assets/' . $name,
            'browser_download_url' => 'https://github.com/thefrosty/wp-utilities/releases/download/99.0.0/' . $name,
            'download_count' => 0,
        ];
    }

    private function findUpdateChecker(string $slug): ?PluginUpdateChecker
    {
        global $wp_filter;

        $hook = $wp_filter['site_transient_update_plugins'] ?? null;
        if (!$hook instanceof WP_Hook) {
            return null;
        }

        foreach ($hook->callbacks as $callbacks) {
            foreach ($callbacks as $callback) {
                $function = $callback['function'] ?? null;
                if (
                    is_array($function) &&
                    ($function[0] ?? null) instanceof PluginUpdateChecker &&
                    $function[0]->slug === $slug
                ) {
                    return $function[0];
                }
            }
        }

        return null;
    }

    private function assertGitHubApi(PluginUpdateChecker $updateChecker, bool $authenticated): GitHubApi
    {
        $api = $updateChecker->getVcsApi();
        $this->assertInstanceOf(GitHubApi::class, $api);
        $this->assertSame($authenticated, $api->isAuthenticationEnabled());
        $this->assertTrue(new ReflectionProperty(GitHubApi::class, 'releaseAssetsEnabled')->getValue($api));

        return $api;
    }

    private function removeUpdateChecker(PluginUpdateChecker $updateChecker): void
    {
        $updateChecker->removeHooks();
        $updateChecker->scheduler->removeUpdaterCron();

        remove_action('uninstall_' . $updateChecker->pluginFile, [$updateChecker, 'removeHooks']);
        remove_action('deactivate_' . $updateChecker->pluginFile, [$updateChecker->scheduler, 'removeUpdaterCron']);
        remove_filter('puc_is_slug_in_use-' . $updateChecker->slug, [$updateChecker, 'getAbsolutePath']);
        remove_action('upgrader_process_complete', [$updateChecker->scheduler, 'removeHooksIfLibraryGone'], 1);
        remove_action('upgrader_process_complete', [$updateChecker->scheduler, 'upgraderProcessComplete'], 11);
        remove_all_filters($updateChecker->getUniqueName('vcs_update_detection_strategies'));
        remove_filter('upgrader_pre_download', [$updateChecker->getVcsApi(), 'addDownloadRequestFilters']);

        delete_option($updateChecker->optionName);
        delete_site_option($updateChecker->optionName);
    }

    private function pluginFile(string $slug): string
    {
        return WP_PLUGIN_DIR . '/' . $slug . '/' . $slug . '.php';
    }
}
