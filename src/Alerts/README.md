# Alerts

`TheFrosty\WpUtilities\Alerts` tells the people running a site about problems, without them having to look: in Slack,
by email, or anywhere else you add. The same problem is sent at most once an hour, so a run of failures is one message.

## Quick start

### 1. Say where alerts go

Set one of these, or both, as an environment variable or a constant in `wp-config.php`. Without either, nothing is
hooked or sent, so a local site stays quiet.

| Setting | What it is |
|---|---|
| `ALERT_CHANNEL_EMAIL` | An email address. |
| `ALERT_CHANNEL_SLACK` | A Slack [incoming webhook](#set-up-slack) (`https://hooks.slack.com/…`). Whoever has it can post to the channel, so keep it a secret. |

```php
define('ALERT_CHANNEL_EMAIL', 'you@example.com');
```

Use Slack too, if you can: when email is down, an alert about it can't arrive by email.

### 2. Extend `Alerts`

Hook your alerts in `addAlerts()`. Name each one after its problem, and say what to do about it:

```php
namespace MyPlugin;

use TheFrosty\WpUtilities\Alerts\Alert;
use TheFrosty\WpUtilities\Alerts\Alerts;
use WP_Error;

class SiteAlerts extends Alerts
{
    public const string ID_MAIL = 'mail';

    protected function addAlerts(): void
    {
        $this->addAction('wp_mail_failed', [$this, 'mailFailed']);
    }

    protected function mailFailed(WP_Error $error): void
    {
        $this->send(new Alert(
            self::ID_MAIL,
            'The site can\'t send email',
            sprintf(
                '%s Check the email plugin\'s settings.',
                self::withoutAddresses($error->get_error_message())
            ),
            admin_url('options-general.php')
        ));
    }
}
```

### 3. Add it to the plugin

```php
PluginFactory::create('my-plugin')
    ->add(\MyPlugin\SiteAlerts::fromEnvironment('My Plugin'))
    ->initialize();
```

An email then has the subject `[My Plugin] The site can't send email`, and Slack shows the same as its first line, with
a **See more** link. Without a name, alerts have the site's.

This example is run by `tests/unit/Docs/AlertsReadmeTest.php`.

## Send one from anywhere

`Alerts` works without extending it too, such as in a WP-CLI command or a scheduled task:

```php
use TheFrosty\WpUtilities\Alerts\Alert;
use TheFrosty\WpUtilities\Alerts\Alerts;

Alerts::fromEnvironment('My Plugin')->send(new Alert('import', 'The import stopped', 'It couldn\'t read the file.'));
```

## `Alert`

| Argument | Default | |
|---|---|---|
| `id` | (required) | What it's about. A second alert with the same ID isn't sent within the interval. Add what makes a problem its own, such as `order-7`, to be told about each one. |
| `title` | (required) | What happened, in a few words. |
| `body` | (required) | The details, and what to do about it. Plain text: channels escape it. |
| `url` | `''` | The screen that shows more. |
| `interval` | `HOUR_IN_SECONDS` | Seconds before an alert with this ID can be sent again. `0` sends it every time. |
| `level` | `LogLevel::ERROR` | How bad it is, one of PSR-3's levels. Slack gets 🚨 for an error and worse, ⚠️ for a warning, and no icon below that. Use `LogLevel::INFO` for good news, such as a sale. |

**Keep private information out.** Channels keep what they're sent, so leave out keys, passwords and customers' details.
`self::withoutAddresses($text)` replaces the email addresses in text from elsewhere, such as an error.

## As a PSR-3 logger

`Alerts` implements [PSR-3](https://www.php-fig.org/psr/psr-3/)'s `LoggerInterface`, so it can be given to anything that
takes a logger, or used as one:

```php
$alerts = Alerts::fromEnvironment('My Plugin');

try {
    $importer->run($file);
} catch (Throwable $exception) {
    $alerts->error('The import of {file} stopped', ['file' => $file, 'exception' => $exception]);
}
```

- **The message is the title**, with its `{placeholders}` filled in from the context.
- **The same message is the same problem.** Its ID is the message before the placeholders are filled in, so the next file
  that fails within the hour isn't another alert. Give an `id` to change that.
- **Only errors and worse are sent.** Override `getMinimumLevel()` to change that. `send()` always sends.
- **Email addresses are taken out** of the title and body.

These keys in the context are the rest of the alert, all optional:

| Key | |
|---|---|
| `id` | The alert's ID, instead of the message. |
| `body` | The details, and what to do about it. |
| `exception` | A `Throwable`: its class and message are the body, when there's no `body`. |
| `url` | The screen that shows more. |
| `interval` | Seconds before it can be sent again. |

`LogLevel` is an enum of the levels, from `EMERGENCY` to `DEBUG`, with the same values as `Psr\Log\LogLevel`.
`$level->isAtLeast(LogLevel::ERROR)` compares two, such as for a channel that only wants the worst.

## How it fits together

| Piece | Purpose |
|---|---|
| `Alerts::fromEnvironment($source = '', ...$channels)` | Makes the channels that are in the settings, and adds any you give it. |
| `new Alerts($channels, $source = '')` | The same with only your own channels. |
| `send($alert)` | Sends to every channel, [after the page](#nobody-waits-for-an-alert) when a visitor is waiting. Returns `false` when there's no channel, or the alert was sent within its interval. |
| `hasChannels()` | Whether alerts go anywhere, such as to show it on a settings page. |
| `addAlerts()` | Override it to hook your alerts. It's only called when there's a channel. |
| `log($level, $message, $context)` | PSR-3's method, which `error()`, `critical()` and the others call. |
| `getSentKey($id)` | The transient that remembers an alert was sent. Delete it to let the next one through, once a problem is fixed. |
| `Channels\ChannelType` | An enum of the channels a site can turn on: each case's value is its setting's name, and `create()` makes the channel. |

- **IDs don't clash:** each class and source has its own, so two plugins on a site can both use `mail`.
- **Alerts never break the site:** when a channel fails, the reason is [logged](#did-it-arrive) and the other channels
  still send.
- **No loops:** an alert that's being sent can't start itself again, such as one about email that fails to be emailed.

## Nobody waits for an alert

When a visitor is waiting for a page, `send()` only puts the alert in a queue. WordPress's `shutdown` action, the very
last thing in a request, gives the visitor their page, closes their connection, and then sends the queue. So a slow
Slack or email service never slows a page down. It works after a fatal error too.

- **Servers:** closing the connection first needs PHP-FPM (usual with Nginx) or LiteSpeed. On another server the page is
  sent before the alerts too, but the browser may show it as loading until they're out.
- **WP-Cron and WP-CLI:** alerts are sent right away, because nobody is waiting.
- **To change it:** override `isVisitorWaiting()`. Return `false` to always send right away.

## Did it arrive?

With the [Simple History](https://wordpress.org/plugins/simple-history/) plugin, its log shows every alert: "Sent an
alert to Slack: …", or "Couldn't send an alert to Slack: …" with the reason. There's nothing to set up.

- **The PHP error log has the failures too**, but only look there when `error_log` is set, such as by WordPress's
  `WP_DEBUG_LOG`. Without it, PHP-FPM hands its errors to the web server along with the page, and the page is gone by the
  time an alert is sent. So Nginx's error log doesn't have them.
- **Nothing in either?** Then no channel is set up (`hasChannels()` is `false`): the setting isn't read, or it isn't an
  email address or a Slack webhook. Or the same alert was sent within its interval.
- **To log it somewhere else:** override `record()`.

## Read the settings from somewhere else

Override `getSetting()`, such as for an options page. It's called with each `ChannelType`'s value:

```php
use TheFrosty\WpUtilities\Alerts\Channels\ChannelType;

protected static function getSetting(string $name): string
{
    return match (ChannelType::from($name)) {
        ChannelType::EMAIL => (string)get_option('my_plugin_alert_email', ''),
        ChannelType::SLACK => parent::getSetting($name),
    };
}
```

## Add a channel

Implement `Channels\ChannelInterface`. To log a failure, throw:

```php
use RuntimeException;
use TheFrosty\WpUtilities\Alerts\Alert;
use TheFrosty\WpUtilities\Alerts\Channels\ChannelInterface;

readonly class Webhook implements ChannelInterface
{
    public function __construct(private string $url)
    {
    }

    public function send(Alert $alert, string $source): void
    {
        $response = wp_remote_post($this->url, [
            'body' => ['title' => "[$source] $alert->title", 'text' => $alert->body, 'link' => $alert->url],
        ]);

        if (is_wp_error($response)) {
            throw new RuntimeException($response->get_error_message());
        }
    }
}
```

Then give it to `fromEnvironment()`, next to the ones in the settings:

```php
SiteAlerts::fromEnvironment('My Plugin', new Webhook('https://example.com/hook'));
```

## Set up Slack

1. Create an app at [api.slack.com/apps](https://api.slack.com/apps), from scratch, in your workspace.
2. Under **Incoming Webhooks**, turn them on, click **Add New Webhook**, and choose the channel.
3. Copy the webhook's URL into `ALERT_CHANNEL_SLACK`.
