# AIOM+ (All In One Minify) #

#### Simple caching solution with minification and parsing for CSS, LESS, JS and HTML ####
-----------------------------

AIOM+ (All In One Minify) is a ProcessWire module that improves the performance of your website.
Style sheets, LESS, and JavaScript files can be parsed, minified, and combined into a single file 
by a simple function call. This reduces the server requests, loading time, and bandwidth usage. 
Additionally, the generated HTML source code, Style sheets, and JavaScript files can be minified
automatically (without any programming). Even more: AIOM+ can enhance ProcessWire's built-in template
caching to **noticeably** speed up your site.

**NOTE**: This forked version includes several pull requests, fixes, and modifications from the
unmaintained [original AIOM+](https://github.com/FlipZoomMedia/ProcessWire-AIOM-All-In-One-Minify) 
created by [David Karich](https://processwire.com/modules/author/david-karich/) @ [flipzoom.de](https://www.flipzoom.de/). 
Template caching (from version 4.0.0) is developed by [me](https://processwire.com/modules/author/matjazp/).
See CHANGELOG.md or source files for more info. 

**NOTE:** The minification process, especially in automatic mode, can actually increase page rendering time!
Years ago, minification offered a fine improvement for some websites, but browsers and HTTP servers are 
now much better, and minifying assets may offer only a marginal performance benefit in narrow cases. 
Also, both JS and CSS change rapidly, and new syntaxes will likely to lead to broken code.
I recommend minifying your assets in advance, then set up template caching and enable
AIOM+ caching. Or use a commercial product [ProCache](https://processwire.com/store/pro-cache/).

**WARNING:** If you implement manual minifying of CSS/LESS/JS files (by calling API function in your template 
files) and you uninstall this module, your templates relying on AIOM+ may fail! I don't use LESS or Domain sharding, so
I never tested it.

- - -

**Information**

* All paths are relative to the template folder. URLs in css files will be automatically corrected. Nothing needs to be changed. 
* If you change the source CSS/LESS/JS files, AIOM+ automatically regenerates parsed/combined assets and, when template caching is enabled, also clears the page cache.
* During development, you can enable developer mode. Files are parsed and combined but not minified and browser caching is prevented. 
* You can use the short syntax `\AIOM` (or just `AIOM` if your template file is in ProcessWire namespace) or use the full class name `\AllInOneMinify` (`AllInOneMinify` in ProcessWire namespace) in your templates. 
* The generated files can be delivered via a subdomain (Domain sharding / Cookieless domain).
* **NOTE**: There are a few unsupported LESS features: 
    * Evaluation of JavaScript expressions within back-ticks
    * Definition of custom functions

## Table Of Contents ##

* [Installation](#installation)
* [Caching](#caching)
* [Minification](#minification)
* [Minify Stylesheets and parse LESS files](#minify-stylesheets-and-parse-less-files)
* [LESS variables access in multiple files](#less-variables-access-in-multiple-files)
* [Minify Javascripts](#minify-javascripts)
* [Conditional loading](#conditional-loading)
* [Directory Traversal Filter](#directory-traversal-filter)
* [Exclude minified files](#already-minified-files-no-longer-minified)
* [Minify HTML automatically](#minify-html)
* [Minify CSS automatically](#minify-css)
* [Minify JS automatically](#minify-js)
* [Development mode](#development-mode)
* [Changelog](#changelog)
* [Others](#questions-or-comments)

<a name='instalation'></a>
## Installation ##

AIOM+ 4.1.6 requires ProcessWire 3.0.253 or later and PHP 8.1 or later.

1. Copy the files for this module to /site/modules/AllInOneMinify/
2. In admin: Modules > Refresh.
3. Install Module "AIOM+ (All In One Minify) for CSS, LESS, JS and HTML".

<a name='caching'></a>
## Caching

Caching makes your website faster. Instead of building the same page for every visitor, AIOM+ can send a saved copy. If there is no fresh copy, ProcessWire builds the page as usual.

AIOM+ serves saved copies to visitors who are not logged in. You don't have to turn on minification to use caching.

AIOM+ assumes that each page is served over a single protocol, either HTTP or HTTPS. If your website supports HTTPS, configure your web server to redirect HTTP requests to HTTPS before they reach PHP.

### Step 1: Turn on caching for your templates

1. In the ProcessWire admin, go to **Setup → Templates** and open a template.
2. Open the **Cache** tab and turn on caching.
3. Set **Cache Time** to how long a saved copy should last. For example, enter `3600` for one hour.
4. Under **Cache when rendering pages for these users**, choose **Guests only**.
5. Under **Page Save / Cache Expiration**, choose when to clear saved copies. If you're unsure, choose **Clear cache for the saved page only (default)**.
6. Click **Save**. Repeat for each template you want to cache.

### Step 2: Connect AIOM+ to your website

Your website needs to load `AIOMcache.php`. Pick **only one** method:

- [Method 1: Include from index.php](#method-1-include-from-indexphp) is the easiest. Start here if you're unsure.
- [Method 2: Use PHP auto_prepend_file](#method-2-use-php-auto_prepend_file) leaves `index.php` alone but needs a PHP setting.
- [Method 3: Include from ProcessWire configuration](#method-3-include-from-processwire-configuration) needs neither of those changes, but is slower.

#### Method 1: Include from index.php

Open `index.php` in the main folder of your website, next to the `site` and `wire` folders. Add this line after `namespace ProcessWire;` and before the code that starts ProcessWire, then save the file:

~~~php
include_once __DIR__ . '/site/modules/AllInOneMinify/AIOMcache.php';
~~~

If a ProcessWire update replaces `index.php`, add the line again.

#### Method 2: Use PHP auto_prepend_file

This works with PHP CGI or FastCGI when [.user.ini settings](https://www.php.net/manual/en/configuration.file.per-user.php) are enabled. If you're unsure, ask your hosting provider or use Method 1.

**Create the file.** Create `aiom-prepend.php` in the `site` folder and add the code below. The `if` line makes sure AIOM+ runs only for your site's main `index.php`:

~~~php
<?php
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== realpath(dirname(__DIR__) . '/index.php')) return;

include_once __DIR__ . '/modules/AllInOneMinify/AIOMcache.php';
~~~

**Tell PHP about it.** Open or create `.user.ini` in the same folder as the main `index.php`. Pick the example for your server, remove the `;` from that setting, and replace the example path with the full path to your file. Use `/` even on Windows.

~~~ini
; Windows
; auto_prepend_file = "C:/inetpub/example/site/aiom-prepend.php"
; Linux
; auto_prepend_file = "/var/www/example/site/aiom-prepend.php"
; macOS
; auto_prepend_file = "/Users/alex/Sites/example/site/aiom-prepend.php"
~~~

If your site already uses a prepend file, ask a developer to add the AIOM+ code to it. Don't replace the existing setting with a second file.

**Check and wait.** Your web server should block access to `.user.ini`. Open `https://your-website.com/.user.ini` using your own site's address. If you can read or download the file, ask your hosting provider to block it. PHP normally takes up to five minutes to pick up the setting, but your server may use a different interval.

**To turn it off later:** Remove the setting from `.user.ini` and wait for PHP to pick up the change before deleting the prepend file. **If you delete the file first, the site may stop working!**

#### Method 3: Include from ProcessWire configuration

This is the slowest method because ProcessWire does some startup work before it reads your site settings. Use it if you can't use either of the other methods.

Open `/site/config.php`, or `/site/config-dev.php` if that file exists. Add this line after your settings, inside the PHP code. If the file ends with `?>`, put the line before it. Save the file.

~~~php
include_once $config->paths->siteModules . 'AllInOneMinify/AIOMcache.php';
~~~

### Step 3: Turn on AIOM+ caching

1. In the ProcessWire admin, open the AIOM+ module settings.
2. Open the **Caching** tab.
3. Tick **Enable AIOM+ template caching** and click **Save**.

<a name='check-whether-aiom-served-a-cached-page'></a>
### Check that it works

Open a private browser window and visit a page that uses a template you set up in Step 1. Use an address without a `?`, then reload the page. To confirm AIOM+ served a saved copy, view the page source and look for `data-cache='AIOM'` on the opening `<body>` tag or `<!--AIOM-->` at the end. You can also look for `X-AIOM-Cache: HIT` in your browser's Network tab.

### Something went wrong?

If the site shows an error after you edited a PHP file, undo the line you added. If you used Method 2, remove the `.user.ini` setting first and wait for PHP to pick up the change before deleting the prepend file.

### Exclude specific requests

Some tools ask for Markdown instead of the usual web page. Markdown is a plain-text format. By default, AIOM+ does not serve its saved HTML if the request's `Accept` header contains `text/markdown` or the address ends in `/index.md` (ignoring anything after `?`).

AIOM+ does not make Markdown or check whether your site offers it. It lets the request go through as usual. If your site does not offer Markdown, there is nothing you need to do.

**Change the rules (optional).** Open the file where you load `AIOMcache.php` in [Step 2](#step-2-connect-aiom-to-your-website). Add your `$aiom` settings just above your existing `include_once` line. The example uses Method 1's include; keep the include for the method you chose.

This example skips the early cache for the homepage and the news index, while keeping both default Markdown rules:

~~~php
$aiom['aiomNoCachePaths'] = ['/', '/news/'];
include_once __DIR__ . '/site/modules/AllInOneMinify/AIOMcache.php';
~~~

Each setting replaces just that list. Leave a setting out to keep its default, or set it to `[]` to turn that check off. If any rule matches, AIOM+ skips the early cache. ProcessWire can still use its own saved HTML.

| Setting | What it does | Default |
| --- | --- | --- |
| `aiomNoCachePaths` | Matches the exact page path, with a slash at both ends. Capital letters matter. `/news/` does not cover `/news/page2/`. | `[]` (none) |
| `aiomNoCacheHeaders` | Looks for text anywhere in a request header, ignoring capital letters. Use PHP's name for the header, such as `HTTP_ACCEPT` for `Accept`. | `['HTTP_ACCEPT' => 'text/markdown']` |
| `aiomNoCacheSuffixes` | Matches the end of the address as requested, before the web server changes it. Capital letters matter. Anything after `?` is ignored. | `['/index.md']` |

### HTTP headers on cached pages

Headers are extra information the server sends with a page. AIOM+ saves `Vary` and `Link` with the cached page (in `cache.json`) and sends them again when it serves that page. You don't need to add any headers just to turn caching on.

If your page sends two `Link` headers, AIOM+ saves and sends both. If the page sends neither `Vary` nor `Link`, AIOM+ adds neither. It never saves cookies or other HTTP headers in `cache.json`.

For example, a site that offers both HTML and Markdown at `/news/` might send these headers with the HTML page.

~~~http
Vary: Accept
Link: </news/index.md>; rel="alternate"; type="text/markdown"
~~~

- `Vary: Accept` tells browsers and proxies to check which format the visitor requested before reusing a saved copy.
- `Link` tells visitors where to find the Markdown version. AIOM+ reads this HTTP header directly. A `<link>` tag in the HTML is optional.

<a name='template-changes-and-guest-access'></a>
### Template changes

When you edit a template file, visitors may still see the saved page until it expires or the cache is cleared. AIOM+ can watch files for you and clear the saved page when a watched file is newer. This also works if you use ProcessWire's template cache without turning on AIOM+ caching.

1. In the AIOM+ settings, open **Caching** and find **Additional cache clear options**.
2. Enter one file name per line, relative to `/site/templates/`. For example, enter `basic-page.php` or `_init.php`.
3. Use `{template_files}` to watch the template's own file (including an alternate file if configured) and any files it is set to run before or after it. Use `{config_template_files}` to watch the site-wide files set to run before or after templates. Put each placeholder on its own line.

### Who sees the cached page

AIOM+ leaves AJAX requests (`X-Requested-With: XMLHttpRequest`), URL segments and alternative template files to ProcessWire. They can still use ProcessWire’s template cache. Numbered pages such as `/news/page2/` keep their own AIOM+ cache entries.

AIOM+ serves cached pages only to guests, even if ProcessWire's template cache is set to include logged-in users. It also skips POST requests and GET requests with query parameters, such as `/search/?q=hello`.

ProcessWire sets a `wire_challenge` or `wires_challenge` cookie on login. AIOM+ skips any request with one of those cookies. Logging out removes it; letting the session time out can leave it in place for up to 30 days. See [Check that it works](#check-that-it-works) for how to spot a cached page.

### After upgrading

Older cached pages still work. To pick up changes to scripts added by other modules or to the saved headers, open **AIOM+ → Caching**, check **Clear page cache**, and save the settings. To clear minified CSS/JS instead, check **Clear minified files** in the **Minifying** tab. Both actions also clear ProcessWire's template cache. The checkboxes apply only to that save; each page is cached again on a later eligible guest visit.

### For developers

#### Per-page cache deadline

A page can change just because time passes. For example, a page that lists today's events should not keep showing yesterday's list after midnight. With AIOM+ template caching enabled, you can keep the template's usual cache time and give that page an earlier expiry when needed.

Set `_aiomCacheDeadline` on the current `$page` while rendering it. Pass an **integer Unix timestamp** (seconds since the Unix epoch), not a duration or a date string. For a list that changes at midnight in the site's configured timezone:

~~~php
$nextMidnight = new \DateTimeImmutable('tomorrow midnight');
$page->setQuietly('_aiomCacheDeadline', $nextMidnight->getTimestamp());
~~~

AIOM+ reads the deadline from the page in memory. `set()` would work too, but `setQuietly()` avoids tracking the deadline as a page change. No custom field or `$page->save()` is needed.

AIOM+ uses whichever comes first: the normal template expiry or the deadline. With a one-hour cache, a page rendered at 23:50 expires at midnight; one rendered at 14:00 still expires at 15:00. When the deadline passes, AIOM+ tells ProcessWire to rebuild the page on the next eligible request, even if the normal cache time has not run out. An unset or non-integer deadline leaves the normal expiry unchanged. This setting does not affect cached CSS or JavaScript.

#### Hooks, headers, and other formats

- **Hooks can run on saved HTML.** When a request skips AIOM+, ProcessWire can still read the same HTML file and run page hooks again. Check that a script or attribute is not already there before adding it. Clearing the page cache in ProcessWire removes the shared file.
- **Reading the cache does not extend its life.** A page saved at 10:00 for an hour still expires at 11:00 if read again at 10:45. To render without reading or updating the cache, use `$page->render(['allowCache' => false])`.
- **Only cache HTML all guests can share.** AIOM+ captures the HTML at `Page::render` hook priority `199`. If a hook changes the HTML for individual visitors, turn off template caching for those pages or handle the difference in the browser.
- **Set shared headers before AIOM+ saves them.** Set them in the template or in a `Page::render` hook that runs before priority `1100`.
- **Set `Content-Type` when returning another format.** If you convert the rendered HTML to another format, set the correct header before AIOM+ saves the page. AIOM+ never replaces saved HTML with another format. If the first request returns Markdown and the template set an earlier deadline, AIOM+ discards that new copy so the next HTML request can rebuild it with the right deadline.

<a name='minification'></a>
## Minification ##

You can minify generated HTML source, CSS/LESS and JS files. CSS and JS files can be minified automatically 
or manually. In automatic mode, AIOM+ parses the generated HTML and replaces the reference to CSS/JS files with
the minified version. In manual mode, you call the API function in your template file to minify files. 
**Don't mix both methods** otherwise on-demand API names might override automatic pipeline!

<a name='minify-stylesheets-and-parse-less-files'></a>
## Minify Stylesheets and parse LESS files manually ##

Minification of a single file:

~~~html
<!-- CSS Stylesheet -->
<link rel="stylesheet" href="<?php echo AllInOneMinify::CSS('css/stylesheet.css'); ?>">

<!-- LESS file -->
<link rel="stylesheet" href="<?php echo AllInOneMinify::CSS('css/stylesheet.less'); ?>">
~~~

Minify multiple files into one file, even mixing CSS and LESS:

~~~html
<link rel="stylesheet" href="<?php echo AllInOneMinify::CSS(['css/file-1.css', 'css/file-2.less', 'css/file-3.css', 'css/file-4.less']); ?>">
~~~

**Tip:** You can also use the short syntax `"AIOM"`. For example, `AIOM::CSS()`.

<a name='less-variables-access-in-multiple-files'></a>
## LESS variables access in multiple files ##

Do you have a LESS file in which you define colors and another LESS file that defines the actual layout?
Now you need in the layout LESS file access to the variables of the color LESS file?
It's easier than you think. Through a simple referencing of source LESS file. For example: 

~~~html
<link rel="stylesheet" href="<?php echo AIOM::CSS('css/color.less'); ?>">
...
<link rel="stylesheet" href="<?php echo AIOM::CSS('css/layout.less'); ?>">
~~~

Example content of `color.less`

~~~css
@my-color: #ff0000;
~~~

Example content of `layout.less`

~~~css
@import (reference) "css/color.less";

body {
    background-color: @my-color;
}
~~~

Find the complete documentation of LESS at www.lesscss.org

<a name='minify-javascripts'></a>
## Minify Javascripts manually##

Minification of a single file:

~~~html
<script src="<?php echo AIOM::JS('js/javascript.js'); ?>"></script>
~~~

Minify multiple files into one file:

~~~html
<script src="<?php echo AIOM::JS(['js/file-1.js', 'js/file-2.js', 'js/file-3.js', 'js/file-4.js']); ?>"></script>
~~~

<a name='conditional-loading'></a>
## Conditional loading ##

Since AIOM+ version 3.1.1 javascripts, stylesheets and LESS files can be loaded based on a API selector. 
Here is an example of conditional loading: 

~~~html
$stylesheets  = [
    'css/reset.css',
    'css/main.less',
    [
        'loadOn'  => 'id|template=1002|1004|sitemap', 
        'files'   => ['css/special.css', 'css/special-theme.less']
    ]
];
          
<link rel="stylesheet" href="<?php echo AIOM::CSS($stylesheets); ?>" />
~~~

The same you can do with `AIOM::JS()`. `loadOn` must be an [ProcessWire API selector](https://processwire.com/docs/selectors/).

<a name='directory-traversal-filter'></a>
## Directory Traversal Filter ##

By default, only files can be included, which are in the ProcessWire template folder. If you wish to
add files outside that folder, you have to activate the backend "Allow Directory Traversal" option. 
Then you can jump back in the path. For example: 

~~~html
AIOM::CSS('../third-party-packages/package/css/example.css');
~~~
**All paths are still automatically corrected!**

<a name='already-minified-files-no-longer-minified'></a>
## Already minified files excluded from minification ##

Files with the abbreviation ".min" or "-min" at the end of the file name and before the file extension 
are excluded from minification. 

<a name='minify-html'></a>
## Minify HTML automatically ##

Enable **HTML minify** on the **Minifying** tab. AIOM+ removes ordinary HTML comments and reduces indentation between tags to a single space. It keeps quoted attribute values, recognized framework comments and the contents of blocks such as `<pre>`, `<textarea>`, `<script>` and `<noscript>` intact.

AIOM+ skips whitespace reduction when it detects a rule such as `white-space: pre-wrap` in the HTML. It cannot see rules in external stylesheets. If those rules make spaces or line breaks between elements visible, check the page with HTML minification enabled.

<a name='minify-css'></a>
## Minify CSS automatically ##

The HTML source code is searched for **internal** links to Stylesheet (.css) files and they are automatically 
replaced with minified version. Simply enable the option under the Minifying tab. No change to the source
(template file) is needed. The following line:

~~~html
<link rel="stylesheet" href="<?php echo $config->site->templates . 'file.css'; ?>">
~~~

is replaced with:

~~~html
<link rel="stylesheet" href="/site/assets/aiom/css_81c54f1249c3deab897bb50ba39eaf5.css">
~~~

<a name='minify-js'></a>
## Minify JS automatically ##

The HTML source code is searched for **internal** JavaScript files (.js) and they are automatically replaced 
with minified version. No change to the source (template file) is needed. The following line:

~~~html
<script src="<?php echo $config->site->templates . 'file.js'; ?>">
~~~

is replaced with:

~~~html
<script src="/site/assets/aiom/js_81c54f1249c3deab897bb50ba39eaf5.js">
~~~

<a name='development-mode'></a>
## Development mode ##

If you are currently in the development of the site, caching can be a problem. For this, you can enable
the development mode. The files will be combined (when using CSS() or JS() in your template files)
but not minified and re-generated at each call. Also, a no-cache GET parameter is appended
with a timestamp to prevent browser caching. For example:
`css_031ea978b0e6486c828ba444c6297ca5_dev.css?no-cache=1335939007`

<a name='changelog'></a>
## Changelog ##

See CHANGELOG.md

<a name='questions-or-comments'></a>
## Questions or comments? ##

For any questions, suggestions or bugs, please create a ticket on [GitHub](https://github.com/matjazpotocnik/ProcessWire-AIOM-All-In-One-Minify). 
