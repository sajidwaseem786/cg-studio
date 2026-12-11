<?php

namespace App\Http\Controllers;

use App\Models\FrameAnnotation;
use App\Services\Review\Annotations;
use RuntimeException;

/** Downloads the Square X removal mask (white = remove, black = preserve) at the source image size. */
class RemovalMaskController extends Controller
{
    public function __invoke(FrameAnnotation $annotation)
    {
        \Illuminate\Support\Facades\Gate::authorize('view', $annotation->shot->project);
        try {
            $png = Annotations::maskPng($annotation);
        } catch (RuntimeException $e) {
            abort(422, $e->getMessage());
        }

        return response($png, 200, ['Content-Type' => 'image/png', 'Content-Disposition' => 'attachment; filename="CG_Studio_Removal_Mask_'.$annotation->asset_id.'_v'.$annotation->asset_version_id.'.png"']);
    }
}
