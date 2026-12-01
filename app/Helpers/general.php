<?php

use Carbon\Carbon;
// use \Intervention\Image\Facades\Image;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver;
function carbon($time)
{
    return new Carbon($time);
}


function user($guard=null)
{
    return auth($guard)->user();
}


function dotToHtmlArray($string = ''){
    $array = explode('.', $string);

    if (count($array) < 2) {
        return $string;
    }

    $name = array_shift($array);

    foreach ($array as $item){
        $name .= "[$item]";
    }

    return $name;
}

function htmlArrayToDot($arrayString = ''){
    if (!str($arrayString)->contains('[')){
        return $arrayString;
    }

    return str($arrayString)->replace(['[', ']'], ['.', '']);
}

function str_to_title($string): string
{
    return str($string)
        ->title()
        ->replace(['_', '.'], ' ')
        ->value();
}

function resizeBase64Image($base64, $scale)
{
    $scale = $scale ?? 1;

    $manager = new ImageManager(new Driver());
    $image   = $manager->read($base64);

    $image->resize(
        (int) round($scale * $image->width()),
        (int) round($scale * $image->height())
    );

    return $image->toPng()->toDataUri();
}

/**
 * Import map for layouts/redesign.blade.php.
 *
 * The surface editor modules (public/canvas/*.js) import each other with plain relative URLs and the
 * server sends no Cache-Control, so browsers kept using old copies after a deploy. Each module is mapped
 * to a URL with its file time, so a changed file is always downloaded again.
 */
function editorImportMap(): array
{
    $imports = [
        'three'         => 'https://unpkg.com/three@0.161.0/build/three.module.js',
        'three/addons/' => 'https://unpkg.com/three@0.161.0/examples/jsm/',
    ];

    foreach (['CanvasManager.js', 'ArtSelection.js', 'CanvasApi.js'] as $module) {
        $path = public_path("canvas/{$module}");
        if (is_file($path)) {
            $imports[asset("canvas/{$module}")] = asset("canvas/{$module}") . '?v=' . filemtime($path);
        }
    }

    return $imports;
}

/**
 * Format company name with ID for "My Workspace" companies
 * 
 * @param string $companyName
 * @param int $companyId
 * @param int $padLength Length to pad the ID (default: 2)
 * @return string
 */
function formatCompanyName($companyName, $companyId, $padLength = 2)
{
    if ($companyName === 'My Workspace') {
        return $companyName . '_' . str_pad($companyId, $padLength, '0', STR_PAD_LEFT);
    }
    
    return $companyName;
}