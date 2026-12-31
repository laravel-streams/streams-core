<?php

namespace Anomaly\Streams\Platform\Asset;

use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Contracts\Config\Repository;
use Anomaly\Streams\Platform\Application\Application;

/**
 * Class AssetPaths
 *
 * @link       http://pyrocms.com/
 * @author     PyroCMS, Inc. <support@pyrocms.com>
 * @author     Ryan Thompson <ryan@pyrocms.com>
 */
class AssetPaths
{

    /**
     * Predefined paths.
     *
     * @var array
     */
    protected $paths = [];

    /**
     * The config repository.
     *
     * @var Repository
     */
    protected $config;

    /**
     * The request object.
     *
     * @var Request
     */
    protected $request;

    /**
     * The application object.
     *
     * @var Application
     */
    protected $application;

    /**
     * Create a new AssetPaths instance.
     *
     * @param Repository $config
     * @param Request $request
     */
    public function __construct(Repository $config, Request $request, Application $application)
    {
        $this->config      = $config;
        $this->request     = $request;
        $this->application = $application;

        $this->paths = $config->get('streams::assets.paths', []);
    }

    /**
     * Get the paths.
     *
     * @return array|mixed
     */
    public function getPaths()
    {
        return $this->paths;
    }

    /**
     * Set the paths.
     *
     * @param  array $paths
     * @return $this
     */
    public function setPaths(array $paths)
    {
        $this->paths = $paths;

        return $this;
    }

    /**
     * Add an image path hint.
     *
     * @param $namespace
     * @param $path
     * @return $this
     */
    public function addPath($namespace, $path)
    {
        $this->paths[$namespace] = rtrim($path, '/\\');

        return $this;
    }

    /**
     * Get a single path.
     *
     * @param $namespace
     * @return string|null
     */
    public function getPath($namespace)
    {
        return array_get($this->paths, $namespace);
    }

    /**
     * Return the hinted extension.
     *
     * @param $path
     * @return string
     */
    public function hint($path)
    {
        $hint = $this->extension($path);

        foreach ($this->config->get('streams::assets.hints', []) as $extension => $hints) {
            if (in_array($hint, $hints)) {
                return $extension;
            }
        }

        return $hint;
    }

    /**
     * Return the extension of the path.
     *
     * @param $path
     * @return string
     */
    public function extension($path)
    {
        return pathinfo($path, PATHINFO_EXTENSION);
    }

    /**
     * Return the real path for a given path.
     *
     * @param $path
     * @return string
     * @throws \Exception
     */
    public function realPath($path)
    {
        if (is_string($path) && strpos($path, "\0") !== false) {
            throw new \InvalidArgumentException('Asset path contains null bytes.');
        }

        $hintRoot = null;

        if (Str::contains($path, '::')) {

            list($namespace, $relativePath) = explode('::', $path, 2);

            if (!isset($this->paths[$namespace])) {
                throw new \Exception("Path hint [{$namespace}::{$relativePath}] does not exist!");
            }

            $hintRoot = rtrim($this->paths[$namespace], '/\\');
            $path     = $hintRoot . '/' . ltrim($relativePath, '/\\');
        }

        if (strpos($path, '?v=')) {
            $path = substr($path, 0, strpos($path, '?v='));
        }

        if ($hintRoot !== null && !$this->isRemoteUrl($hintRoot) && !$this->isPathWithinRoot($path, $hintRoot)) {
            throw new \InvalidArgumentException("Asset path [{$path}] escapes registered path hint.");
        }

        return $path;
    }

    /**
     * Determine whether a resolved path is allowed for asset loading.
     *
     * Remote URLs (`http://`, `https://`, `//`) and local paths residing
     * inside one of the registered asset path hints are allowed.
     *
     * @param  string $path
     * @return bool
     */
    public function isAllowedPath($path)
    {
        if (!is_string($path) || $path === '' || strpos($path, "\0") !== false) {
            return false;
        }

        if ($this->isRemoteUrl($path)) {
            return true;
        }

        foreach ($this->paths as $root) {
            if (!is_string($root) || $root === '' || $this->isRemoteUrl($root)) {
                continue;
            }

            if ($this->isPathWithinRoot($path, $root)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Return whether a path is a remote HTTP(S) or protocol-relative URL.
     *
     * @param  string $path
     * @return bool
     */
    protected function isRemoteUrl($path)
    {
        return (bool) preg_match('#^(?:https?:)?//#i', (string) $path);
    }

    /**
     * Verify that a local file or glob path resides strictly inside a root directory.
     *
     * @param  string $path
     * @param  string $root
     * @return bool
     */
    protected function isPathWithinRoot($path, $root)
    {
        $realRoot = realpath($root);

        if ($realRoot === false) {
            return false;
        }

        // For glob patterns, inspect the non-wildcard directory prefix.
        $target = $path;

        if (strpbrk($target, '*?[') !== false) {
            while ($target !== '' && strpbrk($target, '*?[') !== false) {
                $parent = dirname($target);

                if ($parent === $target) {
                    return false;
                }

                $target = $parent;
            }
        }

        $realTarget = realpath($target);

        if ($realTarget === false) {
            // Walk up to the nearest existing ancestor if the file has not been created yet,
            // while rejecting explicit parent-directory traversal segments.
            if (preg_match('#(^|[\\\\/])\.\.($|[\\\\/])#', $path)) {
                return false;
            }

            $ancestor = $target;

            while ($ancestor !== '' && $realTarget === false) {
                $parent = dirname($ancestor);

                if ($parent === $ancestor) {
                    return false;
                }

                $ancestor   = $parent;
                $realTarget = realpath($ancestor);
            }

            if ($realTarget === false) {
                return false;
            }
        }

        $normalizedRoot   = rtrim(str_replace('\\', '/', $realRoot), '/');
        $normalizedTarget = rtrim(str_replace('\\', '/', $realTarget), '/');

        if (DIRECTORY_SEPARATOR === '\\') {
            $normalizedRoot   = strtolower($normalizedRoot);
            $normalizedTarget = strtolower($normalizedTarget);
        }

        return $normalizedTarget === $normalizedRoot
            || strpos($normalizedTarget, $normalizedRoot . '/') === 0;
    }

    /**
     * Return the output path.
     *
     * @param $collection
     * @return string
     */
    public function outputPath($collection)
    {
        /*
         * If the path is already public
         * then just use it as it is.
         */
        if (Str::contains($collection, public_path())) {
            return str_replace(public_path(), '', $collection);
        }

        /*
         * Get the real path relative to our installation.
         */
        $path = str_replace(base_path(), '', $this->realPath($collection));

        /*
         * Build out path parts.
         */
        $directory   = ltrim(dirname($path), '/\\') . '/';
        $application = $this->application->getReference();
        $filename    = basename($path, $this->extension($path)) . $this->hint($path);

        if (starts_with($directory, 'vendor/')) {
            $directory = substr($directory, 7);
        }

        if (starts_with($directory, './')) {
            $directory = in_array($this->request->segment(1), ['admin', 'installer']) ? 'admin/' : 'public/';
        }

        return "/app/{$application}/assets/{$directory}{$filename}";
    }
}
