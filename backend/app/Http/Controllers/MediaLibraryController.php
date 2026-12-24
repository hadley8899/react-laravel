<?php

namespace App\Http\Controllers;

use App\Http\Requests\Media\ListAssetsRequest;
use App\Http\Requests\Media\StoreDirectoryRequest;
use App\Http\Requests\Media\UpdateAssetRequest;
use App\Http\Requests\Media\UpdateDirectoryRequest;
use App\Http\Requests\Media\UploadAssetRequest;
use App\Http\Resources\MediaAssetResource;
use App\Http\Resources\MediaDirectoryResource;
use App\Models\MediaAsset;
use App\Models\MediaDirectory;
use App\Models\User;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class MediaLibraryController extends Controller
{
    /** "manage_media" stands for all the others. */
    private function allow(string $permission): void
    {
        abort_unless(Auth::user()->canAny([$permission, 'manage_media']), 403, 'This action is unauthorized.');
    }

    private function company()
    {
        /** @var User $user */
        $user = Auth::user();

        return $user->company;
    }

    public function listDirectories(): AnonymousResourceCollection
    {
        $this->allow('view_media');

        $dirs = MediaDirectory::query()->where('company_id', $this->company()->id)
            ->with('children')
            ->get();

        return MediaDirectoryResource::collection($dirs);
    }

    public function storeDirectory(StoreDirectoryRequest $storeDirectoryRequest): MediaDirectoryResource
    {
        $this->allow('create_media');

        $validated = $storeDirectoryRequest->validated();

        $parent = ($validated['parent_uuid'] ?? null)
            ? MediaDirectory::query()->where('uuid', $validated['parent_uuid'])
                ->where('company_id', $this->company()->id)
                ->firstOrFail()
            : null;

        $dir = MediaDirectory::query()->create([
            'company_id' => $this->company()->id,
            'parent_id' => $parent?->id,
            'created_by' => Auth::id(),
            'name' => $validated['name'],
        ]);

        return new MediaDirectoryResource($dir);
    }

    public function updateDirectory(UpdateDirectoryRequest $req, string $uuid): MediaDirectoryResource
    {
        $this->allow('update_media');

        $dir = MediaDirectory::query()->where('uuid', $uuid)
            ->where('company_id', $this->company()->id)
            ->firstOrFail();

        $data = $req->validated();

        if (isset($data['name'])) {
            $dir->name = $data['name'];
        }

        if (array_key_exists('parent_uuid', $data)) {
            $newParent = $data['parent_uuid']
                ? MediaDirectory::query()
                    ->where('uuid', $data['parent_uuid'])
                    ->where('company_id', $this->company()->id)
                    ->firstOrFail()
                : null;

            for ($above = $newParent; $above !== null; $above = $above->parent) {
                abort_if($above->is($dir), 422, 'A folder cannot be moved inside itself.');
            }

            $dir->parent_id = $newParent?->id;
        }

        $dir->save();

        return new MediaDirectoryResource($dir);
    }

    public function destroyDirectory(string $uuid): Response
    {
        $this->allow('delete_media');

        $dir = MediaDirectory::query()->where('uuid', $uuid)
            ->where('company_id', $this->company()->id)
            ->firstOrFail();

        $dir->delete();

        return response()->noContent();
    }

    public function listAssets(ListAssetsRequest $req): AnonymousResourceCollection
    {
        $this->allow('view_media');

        $req->validated();

        $query = MediaAsset::query()->where('company_id', $this->company()->id)
            ->latest('created_at');

        if ($req->directory_uuid) {
            $dir = MediaDirectory::query()->where('uuid', $req->directory_uuid)
                ->where('company_id', $this->company()->id)
                ->firstOrFail();

            $query->where('directory_id', $dir->id);
        }

        if ($req->search) {
            $query->where(function ($q) use ($req) {
                $q->where('original_name', 'like', "%$req->search%")
                    ->orWhere('alt', 'like', "%$req->search%");
            });
        }

        $perPage = $this->perPage(40);

        $results = $query->paginate($perPage);

        return MediaAssetResource::collection($results);
    }

    public function uploadAsset(UploadAssetRequest $req): MediaAssetResource
    {
        $this->allow('create_media');

        $data = $req->validated();

        $dir = ($data['directory_uuid'] ?? null)
            ? MediaDirectory::query()->where('uuid', $data['directory_uuid'])
                ->where('company_id', $this->company()->id)
                ->firstOrFail()
            : null;

        $file = $data['file'];

        $uuid = (string) Str::uuid();
        $ext = $file->extension(); // From the contents, never the name: these files are public

        $path = "company-{$this->company()->uuid}/$uuid.$ext";

        [$width, $height] = [null, null];
        if (str_starts_with($file->getMimeType(), 'image/')) {
            [$width, $height] = getimagesize($file->getPathname()) ?: [null, null];
        }

        // Store original file
        $file->storeAs(dirname($path), basename($path), ['disk' => 'media']);

        $asset = MediaAsset::query()->create([
            'company_id' => $this->company()->id,
            'directory_id' => $dir?->id,
            'uploaded_by' => Auth::id(),
            'filename' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType(),
            'size' => $file->getSize(),
            'width' => $width,
            'height' => $height,
            'alt' => $data['alt'] ?? null,
        ]);

        return new MediaAssetResource($asset);
    }

    public function updateAsset(UpdateAssetRequest $req, string $uuid): MediaAssetResource
    {
        $this->allow('update_media');

        $asset = MediaAsset::query()->where('uuid', $uuid)
            ->where('company_id', $this->company()->id)
            ->firstOrFail();

        $data = $req->validated();

        if (array_key_exists('alt', $data)) {
            $asset->alt = $data['alt'];
        }

        if (array_key_exists('directory_uuid', $data)) {
            $newDir = $data['directory_uuid']
                ? MediaDirectory::query()
                    ->where('uuid', $data['directory_uuid'])
                    ->where('company_id', $this->company()->id)
                    ->firstOrFail()
                : null;
            $asset->directory_id = $newDir?->id;
        }

        $asset->save();

        return new MediaAssetResource($asset);
    }

    public function destroyAsset(string $uuid): Response
    {
        $this->allow('delete_media');

        $asset = MediaAsset::query()
            ->where('uuid', $uuid)
            ->where('company_id', $this->company()->id)
            ->firstOrFail();

        $asset->delete();

        return response()->noContent();
    }

    public function restoreAsset(string $uuid): MediaAssetResource
    {
        $this->allow('update_media');

        $asset = MediaAsset::onlyTrashed()
            ->where('uuid', $uuid)
            ->where('company_id', $this->company()->id)
            ->firstOrFail();

        $asset->restore();

        return new MediaAssetResource($asset);
    }
}
