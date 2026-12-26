<?php

// A file should declare new symbols (classes, functions, constants, etc.) and cause no other side effects.
// This warning is issued as AIOMCache::cache(); is called at the end
// phpcs:disable PSR1.Files.SideEffects.FoundWithSymbols

// Each class must be in a namespace of at least one level
// No namespace is present here, but that's ok
// phpcs:disable PSR1.Classes.ClassDeclaration.MissingNamespace

// Only comments are longer
// phpcs:disable Generic.Files.LineLength.TooLong

// Allow statments like this: if(...) continue;
// phpcs:disable Generic.ControlStructures.InlineControlStructure.NotAllowed

class AIOMcache
{
    /** @var string */
    private static $rootPath;

    /** @var string */
    private static $aiomCachePath;

    /** @var string */
    private static $logFile;

    /**
     * Serve the requested page if cached and not expired.
     * Optional lists tell AIOM not to use the cache:
     * page paths, request-header values, and URL endings.
     *
     * @author Matjaž Potočnik, AI
     * @param array<mixed> $aiom Optional lists of paths, request headers and URL suffixes to skip.
     * @return bool false if content is not served from cache
     *
     */
    public static function cache(array $aiom = [])
    {
        // By default AIOM+ skips serving from cache when the Accept header contains
        // text/markdown or the path ends in /index.md.
        //
        // To change a default, define the optional $aiom settings array just before
        // the include_once that loads this file. Put it in your root index.php,
        // PHP prepend file, or active ProcessWire config file, depending on your setup.
        // Example: $aiom['aiomNoCachePaths'] = ['/news/']

        $paths = $aiom['aiomNoCachePaths'] ?? [];
        $headers = $aiom['aiomNoCacheHeaders'] ?? ['HTTP_ACCEPT' => 'text/markdown'];
        $suffixes = $aiom['aiomNoCacheSuffixes'] ?? ['/index.md'];
        if (!is_array($headers) || !is_array($suffixes) || !is_array($paths)) return false;

        foreach ($headers as $header => $value) {
            if (is_string($value) && $value !== '' && stripos(self::toString($_SERVER[$header] ?? ''), $value) !== false) {
                return false;
            }
        }

        // Use the URL the browser asked for, because a rewrite can hide /index.md.
        if ($suffixes) {
            $requestPath = parse_url(self::toString($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
            if (!is_string($requestPath)) return false;
            foreach ($suffixes as $suffix) {
                if (is_string($suffix) && $suffix !== '' && str_ends_with($requestPath, $suffix)) {
                    return false;
                }
            }
        }

        self::$rootPath = self::getRootPath();
        if (self::$rootPath === '') return false;

        self::$aiomCachePath = self::$rootPath . '/site/assets/cache/aiom/';
        self::$logFile = self::$rootPath . '/site/assets/logs/aiom.txt';

        $query_string = self::toString($_SERVER['QUERY_STRING'] ?? '');

        // Do not use the cache when ProcessWire login/security cookies are present,
        // when this is not a GET request, when it is AJAX, when the query string has
        // extra parts, or when AIOM caching is off.
        // The usual rewritten query is just ?it=some/page/.
        if (
            isset($_COOKIE['wire_challenge']) || isset($_COOKIE['wires_challenge']) ||
            ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' ||
            ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest' ||
            ($query_string !== '' &&
                (strpos($query_string, 'it=') !== 0 || strpos($query_string, '&') !== false || strpos($query_string, 'it=processwire') !== false)
            ) ||
            !is_file(self::$aiomCachePath . 'aiom.enabled')
        ) {
            //self::log('cache INFO: condition not met ' . $_SERVER['QUERY_STRING']);
            return false;
        }

        $it = self::toString($_GET['it'] ?? '');
        if (strpos($it, '..') !== false) return false;
        $it = trim($it, '/');
        $path = $it === '' ? '/' : '/' . $it . '/';
        if (in_array($path, $paths, true)) return false;
        if ($it !== '') $it .= '/';

        $aiomCacheFile = self::$aiomCachePath . $it . 'cache.json';

        //some general logging, uncomment only for debugging
        //self::log("cache INFO: it: $it, queryString: " . $query_string);

        // If the AIOM cache file is missing, let PW handle the request.
        // This check also stops odd $it values from going further.
        if (!is_file($aiomCacheFile) || !is_readable($aiomCacheFile)) {
            //self::log("cache MISS: /$it no cache file $aiomCacheFile");
            return false;
        }

        //AIOM cache file exists, open it and get "real" Page cache file, cache time and template files
        $aiomCacheFileContent = file_get_contents($aiomCacheFile);
        if ($aiomCacheFileContent === false) {
            self::log("cache ERROR: unreadable $aiomCacheFile");
            return false;
        }
        $aiomCacheFileArr = json_decode($aiomCacheFileContent, true);
        if (!is_array($aiomCacheFileArr) || !isset($aiomCacheFileArr[0], $aiomCacheFileArr[2])) {
            self::log("cache ERROR: invalid format of $aiomCacheFile");
            self::removeCacheFile($aiomCacheFile);
            return false;
        }

        /** @var list<mixed> $aiomCacheFileArr */
        $pageCacheFile = self::toString($aiomCacheFileArr[0]);       //eg. /site/assets/cache/Page/1/page2_1234.cache
        //$pageCacheTime = $aiomCacheFileArr[1];       //eg. 3600 - not used
        $pageCacheExpireTime = is_numeric($aiomCacheFileArr[2]) ? (int) $aiomCacheFileArr[2] : 0; //eg. 1583141543
        //$pageCacheExpireDate = $aiomCacheFileArr[3]; //eg. 2020-02-20 21:57:03 - not used
        //$tplFiles = count($aiomCacheFileArr) > 4 ? $aiomCacheFileArr[4] : []; //eg. /site/templates/basic-page.php
        $tplFiles = isset($aiomCacheFileArr[4]) && is_array($aiomCacheFileArr[4]) ? $aiomCacheFileArr[4] : []; //eg. /site/templates/basic-page.php

        //self::log("cache INFO: cacheTime: $pageCacheTime, cacheExpireTime: $pageCacheExpireTime, cacheExpireDate: $pageCacheExpireDate");

        //check if page cache file expired
        if ($pageCacheExpireTime <= time()) {
            //self::log("cache INFO: $pageCacheFile expired");
            // leave cache.json here for now, we needs the time inside it to see that this saved page
            // is too old and we need to make a fresh one.
            return false;
        }

        //check if one of the template files is newer than page cachefile
        $pageCacheExpireFilemtime = @filemtime($pageCacheFile);
        foreach ($tplFiles as $tplFile) {
            $tplFile = self::toString($tplFile);
            //self::log(sprintf('cache INFO: checking %s, %s', $tplFile, date('Y-m-d H:i:s', @filemtime($tplFile))));
            if (is_file($tplFile) && filemtime($tplFile) > $pageCacheExpireFilemtime) {
                //template file is newer than cachefile, invalidate (remove) cache files for the page
                //self::log(sprintf('cache INFO: %s is newer than %s', $tplFile, $pageCacheFile));
                self::removeCacheFile($aiomCacheFile);
                return false;
            }
        }

        //read the saved html from the page cache file
        $out = @file_get_contents($pageCacheFile);

        if ($out === false || $out === '') {
            // The cache file could not be read or is empty.
            self::log(sprintf('cache ERROR: /%s %s empty or nonexistent', $it, $pageCacheFile));
            self::removeCacheFile($aiomCacheFile);
            return false;
        }

        //we have a content, send it
        //$len = @mb_strlen($out, 'UTF-8');
        self::rewrite($out);
        //self::log(sprintf('cache HIT: /%s sending %s (%d bytes)', $it, $pageCacheFile, $len));

        header('X-AIOM-Cache: HIT');

        // Older cache files don't contain HTTP headers.
        // If headers are available, send only Vary and Link.
        $headers = $aiomCacheFileArr[5] ?? [];
        if (is_array($headers)) {
            foreach ($headers as $header) {
                if (is_string($header) && preg_match('/^(?:Vary|Link):[^\r\n\x00]+$/iD', $header)) {
                    header($header, false);
                }
            }
        }
        /*
        if ($pageCacheExpireFilemtime > 0) {
            header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $pageCacheExpireFilemtime) . ' GMT');
        }
        */
        echo $out;
        exit(0);
    }

    /**
     * Get root path
     * Taken from /wire/core/ProcessWire.php
     *
     * @author Ryan Cramer, modified by Matjaž Potočnik
     * @return string
     *
     */
    private static function getRootPath()
    {
        // current working directory
        $rootPath = realpath('');
        if (!$rootPath || !file_exists($rootPath . '/wire/core/ProcessWire.php')) {
            $rootPath = '';
        }

        if (!$rootPath && !empty($_SERVER['SCRIPT_FILENAME'])) {
            // dirname() correctly handles both Unix and Windows directory separators
            $rootPath = dirname(self::toString($_SERVER['SCRIPT_FILENAME']));
            if (!file_exists($rootPath . '/wire/core/ProcessWire.php')) $rootPath = '';
        }

        if (!$rootPath) {
            // if unable to determine from script filename, assume the web root is 4 levels up
            $rootPath = dirname(__FILE__, 4);
            if (!file_exists($rootPath . '/wire/core/ProcessWire.php')) $rootPath = '';
        }

        if (DIRECTORY_SEPARATOR !== '/') {
            $rootPath = str_replace(DIRECTORY_SEPARATOR, '/', $rootPath);
        }

        //remove trailing / to be consistent with $_SERVER['DOCUMENT_ROOT']
        return rtrim($rootPath, '/');
    }

    /**
     * Open and lock a file, with two short retries if it is busy.
     *
     * @return resource|false
     */
    private static function openLockedFile(string $filename, string $mode)
    {
        $fp = false;
        for ($try = 0; $try <= 2; $try++) {
            if ($try > 0) usleep(100);
            if (!$fp) $fp = @fopen($filename, $mode);
            if ($fp && flock($fp, LOCK_EX)) return $fp;
        }

        if ($fp) fclose($fp);
        return false;
    }

    /**
     * Write to aiom.txt before ProcessWire starts.
     * Based on /wire/core/Log/FileLog.php.
     *
     * @author Ryan Cramer, modified by Matjaž Potočnik
     */
    private static function log(string $str): bool
    {
        $logFile = self::$logFile;
        if (!$logFile) return false;

        // Use the same lock as ProcessWire when it replaces or trims the log.
        $lockFile = $logFile . '.lock';
        $newLock = !file_exists($lockFile);
        $lock = self::openLockedFile($lockFile, 'c');
        if (!$lock) return false;

        try {
            if ($newLock) @chmod($lockFile, 0644);
            $newLog = !file_exists($logFile);
            $fp = self::openLockedFile($logFile, 'a');
            if (!$fp) return false;

            $line = date('Y-m-d H:i:s') . "\t" . $str . PHP_EOL;
            $written = fwrite($fp, $line);
            fclose($fp);
            if ($newLog) @chmod($logFile, 0644);
            return $written === strlen($line);
        } finally {
            fclose($lock);
        }
    }

    /**
     * Add an attribute to the body tag and comment at the end of the HTML
     *
     * @author Matjaž Potočnik
     * @param string $html HTML content (modified by reference)
     * @return bool True if HTML was modified, false otherwise.
     *
     */
    private static function rewrite(&$html)
    {

        // add comment at the end of the document
        $changed = false;
        $c = "<!--AIOM-->";
        if (stripos($html, $c) === false) {
            if (stripos($html, '</html>') !== false) {
                $html = str_ireplace("</html>", "</html>$c", $html);
            } else {
                $html .= $c;
            }

            $changed = true;
        }

        // add an attribute to the body tag
        $c = "data-cache='AIOM'";
        if (stripos($html, $c) === false) {
            if (stripos($html, '<body>') !== false) {
                $html = str_ireplace("<body>", "<body $c>", $html);
                $changed = true;
            } elseif (stripos($html, '<body ') !== false) {
                $html = str_ireplace("<body ", "<body $c ", $html);
                $changed = true;
            }
        }

        //self::log(sprintf('cache INFO: html taged as cache=%s', $changed));
        return $changed;
    }

    /**
     * Returns the given value as a string, or an empty string otherwise.
     *
     * This utility ensures safe string usage in contexts where PHPStan would
     * otherwise complain about mixed types (e.g., when handling superglobals,
     * json decoded values, or filesystem reads).
     *
     * @param mixed $var The value to convert to string if possible.
     * @return string The original string or an empty string if not a string.
     */
    private static function toString($var) {
        return is_string($var) ? $var : '';
    }

    /**
     * Remove cached aiom file
     *
     * @author Matjaž Potočnik
     * @param string $file aiom cache file to remove
     * @return void
     *
     */
    private static function removeCacheFile($file)
    {
        $ret = @unlink($file);
        if ($ret) {
            //self::log(sprintf('cache INFO: cache file expired, %s deleted', $file));
        } else {
            self::log(sprintf('cache ERROR: cache file expired, but %s delete failed', $file));
        }

        //should I delete real cache file too?
        //@unlink($pageCacheFile)
        //No - page cache file is owned by core PageRender and self-invalidates
        //(expiry + template mtime); AIOM's template_files case is handled by
        //the module's checkTemplateFiles() hook at render time.;
    }
}

AIOMcache::cache(is_array($aiom ?? null) ? $aiom : []);
