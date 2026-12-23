# SMSTunnel plugin for Kanboard

Get [Kanboard](https://kanboard.org) notifications as text messages (SMS) through **[SMSTunnel](https://smstunnel.io)**: sent from **your own Android phone**, with **your own number**.

Kanboard hands each text to your SMSTunnel account and your phone sends it from its own SIM. A task that is now yours, a comment, a mention, a task that is overdue: it arrives as a plain text message, on any phone.

The phone that sends the texts needs the SMSTunnel app from Google Play:

<a href="https://play.google.com/store/apps/details?id=io.smstunnel.app"><img src="https://smstunnel.io/google-play-badge.png" alt="Get it on Google Play" height="56"></a>

This plugin is not affiliated with, endorsed by, or sponsored by the Kanboard project.

## What it does

- **Texts to a project's number.** Each project can have one phone number, with its own choice of events: the person on call, the shop's phone, yours.
- **Texts to each user's own number.** Off at first. When an administrator turns it on, every user can type their number in their profile and choose their events.
- **You choose the events**: a task is created, gets another assignee, moves to another column, is closed or opened again, someone comments, someone mentions you, your tasks are overdue, anything else.
- **One text for one event.** A comment that mentions you is one text, not two. All your overdue tasks are one text, not one for each.
- **A test text** from each settings form, sent only to the number saved on that form.
- **The words are Kanboard's own**, so each user reads them in the language of their Kanboard. The plugin's screens are in English, French, German, Romanian and Spanish.

The plugin has no way to text many people at once. It only answers Kanboard's notifications, each one to the number that its owner saved.

Only want a text to yourself for everything that happens on your boards, with nothing to install? Kanboard's own webhook setting does that: see the [Kanboard guide on smstunnel.io](https://smstunnel.io/integrations/kanboard/).

## Requirements

- Kanboard 1.2.20 or later. The plugin was run from start to end on Kanboard 1.2.20, 1.2.30, 1.2.40 and 1.2.60.
- An Android phone with the SMSTunnel app, and an SMSTunnel account. There is a [free plan](https://smstunnel.io/pricing/).
- Your Kanboard server must be able to call `https://smstunnel.io`.

## Install

### From Kanboard's Plugin Directory

SMSTunnel is listed in [Kanboard's plugin directory](https://kanboard.org/plugins.html). In Kanboard, as an administrator, open **Plugins** in the menu of your avatar, then **Plugin Directory**, and click **Install** next to SMSTunnel.

Kanboard installs plugins from that page only when `PLUGIN_INSTALLER` is `true` in its `config.php` (with Kanboard's Docker image: the environment variable `PLUGIN_INSTALLER=true`). It is off by default, and the page then says that your Kanboard is not configured to install plugins from the user interface.

The same from the command line, in Kanboard's folder:

```
./cli plugin:install https://github.com/narcisbodea/kanboard-plugin-smstunnel/releases/download/v1.0.0/SMSTunnel-1.0.0.zip
```

### By hand

1. Download `SMSTunnel-<version>.zip` from the [latest release](https://github.com/narcisbodea/kanboard-plugin-smstunnel/releases/latest).
2. Unzip it in the `plugins` folder of your Kanboard. You should now have `plugins/SMSTunnel/Plugin.php`.

Or clone the repository in that folder:

```
git clone https://github.com/narcisbodea/kanboard-plugin-smstunnel.git plugins/SMSTunnel
```

The folder must be named `SMSTunnel`, with these capital letters. With Kanboard's Docker image, the `plugins` folder is the volume `/var/www/app/plugins`.

The plugin now shows under **Plugins**, in the menu of your avatar.

## Setup

### 1. Your phone and your key

1. Install the [SMSTunnel app from Google Play](https://play.google.com/store/apps/details?id=io.smstunnel.app) on the Android phone that will send the texts, and sign in. Then sign in at [smstunnel.io](https://smstunnel.io) with the same account: the phone is listed under **Phones**.
2. In your [SMSTunnel dashboard](https://dashboard.smstunnel.io/apps), open **Apps → Add an app** and copy its key.

### 2. Kanboard, as an administrator

3. Open **Settings → Integrations**, find **SMSTunnel**, paste the key in **API key** and click **Save**.
4. If each user should be able to get texts on their own number, tick **Let each user get texts on their own phone number**.
5. If you want the address of the task at the end of each text, tick **Add the link of the task to each text**. It needs the **Application URL** from **Settings → Application settings**.

![The SMSTunnel settings of the administrator](docs/settings.png)

### 3. A number for a project

6. Open the project, then **Configure this project → Integrations → SMSTunnel**.
7. Type the phone number with `+` and the country code, for example `+447700900123`. Tick the events and click **Save**.
8. Click **Send a test text**. The text goes to the number you saved.
9. Open **Notifications** in the same menu, tick **SMSTunnel** and click **Save**. Without this tick, the project sends no texts.

![The SMSTunnel settings of a project](docs/project.png)

### 4. Your own number

Only after an administrator ticked **Let each user get texts on their own phone number**.

10. Open **My profile → Integrations → SMSTunnel**.
11. Type your phone number with `+` and the country code. Tick the events and click **Save**. Then try **Send a test text**.
12. Open **My profile → Notifications**, tick **SMSTunnel** under **Notification methods** and click **Save**. On the same page you choose which tasks and which projects you want to hear about. These choices are Kanboard's own and work for texts as they do for e-mail.

![The SMSTunnel settings of a user](docs/user.png)

## The texts

Kanboard writes the sentence. The plugin puts the name of the project in front, adds the title of the task, and for a new comment adds its words:

```
[Shop] Bob Ionescu created the task #12 (Fix the checkout button)
[Shop] Bob Ionescu changed the assignee of the task #12 to Ana Pop (Fix the checkout button)
[Shop] Bob Ionescu moved the task #12 to the column "Ready" (Fix the checkout button)
[Shop] Bob Ionescu commented on the task #12 (Fix the checkout button): Seen on Android too. Can you look today?
[Shop] Bob Ionescu mentioned you in a comment on the task #12 (Fix the checkout button): @ana it is urgent
[Shop] 2 overdue tasks: #6 Pay the invoice, #7 Call the supplier
```

With **Add the link of the task to each text**, the address of the task comes at the end.

## The events

| Tick | Kanboard events | At first |
| --- | --- | --- |
| A task is created | `task.create` | on |
| A task gets another assignee | `task.assignee_change` | on |
| A task moves to another column | `task.move.column` | off |
| A task is closed or opened again | `task.close`, `task.open` | off |
| Someone comments on a task | `comment.create` | on |
| Someone mentions me (users only) | `task.user.mention`, `comment.user.mention` | on |
| My tasks are overdue (users only) | `task.overdue` | on |
| Anything else changes | every other notification of Kanboard: a task is edited, moved inside its column, to another swimlane or to another project; subtasks; files; links; a comment is edited or removed | off |

Overdue tasks are found by Kanboard's daily job (`./cli cronjob`, or `./cli notification:overdue-tasks` alone). Without that job in your cron, there are no texts about overdue tasks.

## Who gets a text

- **A user**: Kanboard decides, as it does for e-mail. Members of the project who ticked SMSTunnel get a text, by their own choice of tasks and projects. The person who made the change never gets a text about it.
- **A project's number**: every event ticked for that project, whoever made the change.

If the same number is saved for a project and for one of its users, that number can get two texts for one event.

## Worth knowing

- **Who can save a number.** The managers of a project, for that project. Each user for themselves, when an administrator allows it. A personal project belongs to one user, so it can have a number only with that same permission. All the texts go out from one phone, yours. SMSTunnel refuses short codes, premium-rate numbers and satellite networks.
- **Comments for managers or administrators only.** A project's number never gets them, and a user gets them only when their role may read them. Kanboard checks this itself from 1.2.58 on. The plugin checks it on every version.
- **Length.** A text is cut at 320 characters, and three dots show the cut. The link, when you asked for one, comes after the cut. One SMS holds 160 characters of the basic alphabet, or 70 when the text has other letters (ă, é, ü, any other script), and a longer text travels as several parts.
- **A busy board makes many texts.** They count in your SMSTunnel plan, and Android limits how many texts an app may send in a short time, so many texts at once take a few minutes to go out. Start with few events.
- **A phone that is offline.** The texts wait in your SMSTunnel account and go out when the phone is online again.
- **Language.** A user's text is in that user's Kanboard language. A project's text is in the language of the person who made the change. On Kanboard older than 1.2.29, a project's text can come in the language of a user who was notified just before.
- **Queue.** Without a queue, Kanboard sends the text during the request, like its other notifications. With a queue plugin, the worker sends it. Each text carries its own `Idempotency-Key`, so a job that runs twice still makes one text.
- **The key.** It is saved in Kanboard's settings, like the settings of other integrations, and administrators can read it. You can delete the key in your SMSTunnel dashboard at any time, and Kanboard can send nothing more.
- **Debug mode.** With `DEBUG` on, Kanboard writes every outgoing request in its log, with its headers. The key is one of them. Turn debug mode off when you are done, and make a new key if that log went to somebody else.

## Settings in config.php

The texts can be made shorter or longer in Kanboard's `config.php`:

```php
// The longest text, in characters, before the link. 320 when this line is missing.
define('SMSTUNNEL_MAX_LENGTH', 160);
```

`SMSTUNNEL_API_URL` is there for tests. A Kanboard that sends real texts leaves it out.

## When something goes wrong

- **"SMSTunnel did not take the text."** The words after it are SMSTunnel's answer. *Invalid or expired API key* means the key in **Settings → Integrations** is not the one from your dashboard.
- **The test text works, but events send nothing.** Check that **SMSTunnel** is ticked in **Notifications** (of the project, or of your profile) and that the event is ticked. Remember that you get no text about your own changes.
- **No "Send a test text" link.** The saved number has no `+` and country code, or the form was not saved yet.
- **The text was handed over but did not arrive.** Open **Messages** in your SMSTunnel dashboard: each text is there with its state. *Sent* means that the phone gave it to the mobile network. Then look at the phone: it must be online, and the app must be allowed to send SMS.
- **Nothing helps.** Turn on Kanboard's debug mode for a moment and read `data/debug.log`: it shows the call to `smstunnel.io` and the answer.

## Privacy

For each text, Kanboard sends to SMSTunnel the phone number and the words of the text: the name of the project, the title of the task, the name of the person who made the change and, for a new comment, the words of the comment. SMSTunnel hands them to your phone, which sends the SMS. The plugin sends nothing else, and nothing at all for events that are not ticked. See the [privacy policy of SMSTunnel](https://smstunnel.io/privacy/).

If the comments of a project must stay on your server, do not tick **Someone comments on a task** for it.

## Responsible use

Text only people who expect it. A user types their own number. A project's number should belong to somebody who asked for these texts. Unsolicited messages from a personal SIM break most carriers' terms of service, so please make sure that your use follows your carrier's terms and the rules of your country.

## Development

The unit tests run in Kanboard's own test setup. From a checkout of Kanboard that has this plugin in `plugins/SMSTunnel`:

```
composer install
./vendor/bin/phpunit -c tests/units.sqlite.xml plugins/SMSTunnel/Test/
```

`make version=1.0.0` builds `SMSTunnel-1.0.0.zip`, with the folder `SMSTunnel` inside.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

MIT, © NARBOWEB SRL. See [LICENSE](LICENSE).
