<?php

namespace Anomaly\Streams\Platform\Image;

use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Anomaly\FilesModule\File\Contract\FileInterface;
use Anomaly\Streams\Platform\Application\Application;

/**
 * Class ImagePaths
 *
 * @link   http://pyrocms.com/
 * @author PyroCMS, Inc. <support@pyrocms.com>
 * @author Ryan Thompson <ryan@pyrocms.com>
 */
class ImagePaths
{

    /**
     * Predefined paths.
     *
     * @var array
     */
    protected $paths = [];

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
     * Create a new ImagePaths instance.
     *
     * @param Request $request
     * @param Application $application
     */
    public function __construct(Request $request, Application $application)
    {
        $this->request     = $request;
        $this->application = $application;

        $this->paths = config('streams::images.paths', []);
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
     * Return the real path for a given path.
     *
     * @param $path
     * @return string
     * @throws \Exception
     */
    public function realPath($path)
    {
        if (is_string($path) && strpos($path, "\0") !== false) {
            throw new \InvalidArgumentException('Image path contains null bytes.');
        }

        if (Str::contains($path, '::')) {
            list($namespace, $relativePath) = explode('::', $path, 2);

            if (!isset($this->paths[$namespace])) {
                throw new \Exception("Path hint [{$namespace}::{$relativePath}] does not exist!");
            }

            $hintRoot = rtrim($this->paths[$namespace], '/\\');
            $resolved = $hintRoot . '/' . ltrim($relativePath, '/\\');

            if (!$this->isRemoteUrl($hintRoot) && !$this->isPathWithinRoot($resolved, $hintRoot)) {
                throw new \InvalidArgumentException("Image path [{$resolved}] escapes registered path hint.");
            }

            return $resolved;
        }

        return $path;
    }

    /**
     * Determine whether a local image path resides inside an allowed root directory.
     *
     * @param  string $path
     * @return bool
     */
    public function isAllowedPath($path)
    {
        if (!is_string($path) || $path === '' || strpos($path, "\0") !== false) {
            return false;
        }

        $roots = array_values($this->paths);

        if (function_exists('public_path')) {
            $roots[] = public_path();
        }

        foreach ($roots as $root) {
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
     * Verify that a local path resides strictly inside a given root directory.
     *
     * @param  string $path
     * @param  string $root
     * @return bool
     */
    protected function isPathWithinRoot($path, $root)
    {
        $realRoot   = realpath($root);
        $realTarget = realpath($path);

        if ($realRoot === false || $realTarget === false) {
            return false;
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
     * Return the output path for an image.
     *
     * @param $path
     * @return string
     */
    public function outputPath(Image $image)
    {
        $path = $image->getImage();

        if ($path instanceof FileInterface) {
            $path = $path->path();
        }

        /*
         * If the path is already public
         * and we don't have alterations
         * then just use it as it is.
         */
        if (Str::contains($path, public_path()) && !$image->getAlterations() && !$image->getQuality()) {
            return str_replace(public_path(), '', $path);
        }

        /*
         * If the path is a file or file path then
         * put it in /app/{$application}/files/disk/folder/filename.ext
         */
        if (is_string($path) && str_is('*://*', $path)) {

            $application = $this->application->getReference();

            list($disk, $folder, $filename) = explode('/', str_replace('://', '/', $path));

            if ($image->getAlterations() || $image->getQuality()) {
                $filename = md5(
                    var_export([$path, $image->getAlterations()], true) . $image->getQuality()
                ) . '.' . $image->getExtension();
            }

            if ($rename = $image->getFilename()) {

                $filename = $rename;

                if (strpos($filename, DIRECTORY_SEPARATOR)) {
                    $directory = null;
                }
            }

            return "/app/{$application}/files/{$disk}/{$folder}/{$filename}";
        }

        /*
         * Get the real path relative to our installation.
         */
        $path = str_replace(base_path(), '', $this->realPath($path));

        /*
         * Build out path parts.
         */
        $filename    = basename($path);
        $directory   = ltrim(dirname($path), '/\\') . '/';
        $application = $this->application->getReference();

        if ($image->getAlterations() || $image->getQuality()) {
            $filename = md5(
                var_export([$path, $image->getAlterations()], true) . $image->getQuality()
            ) . '.' . $image->getExtension();
        }

        if ($rename = $image->getFilename()) {
            $directory = null;
            $filename  = ltrim($rename, '/\\');
        }

        return "/app/{$application}/assets/{$directory}{$filename}";
    }
}
