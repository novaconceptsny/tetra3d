<?php

namespace App\Models;

use App\MediaLibrary\InteractsWithMedia;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Spatie\MediaLibrary\HasMedia;
use Spatie\SchemalessAttributes\Casts\SchemalessAttributes;

class Surface extends Model implements HasMedia
{
    use InteractsWithMedia;

    protected $guarded = ['id'];

    protected $fillable = [
        'name',
        'display_name',
        'data',
        'company_id',
        'tour_id',
        // ... other fillable fields ...
    ];

    public static bool $organiseMediaByCollection = true;

    public $casts = [
        'data' => SchemalessAttributes::class,
        'display_name' => 'string',
    ];

    public static function boot()
    {
        parent::boot();

        static::updated(function (self $model) {
            if ($model->isDirty('name')) {
                $model->addActivity('renamed');
            }
        });

        static::deleted(function(self $model) {
            $model->spots()->detach();

            $model->states()->cursor()->each(
                fn (SurfaceState $state) => $state->delete()
            );
        });
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('main')->singleFile();
        $this->addMediaCollection('background')->singleFile();
        $this->addMediaCollection('shared');
        $this->addMediaCollection('layout');
    }

    public function scopeWithData(): Builder
    {
        return $this->data->modelScope();
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function states()
    {
        return $this->hasMany(SurfaceState::class);
    }


    public function getCurrentState($layout_id)
    {
        return $this->states()->current()->forLayout($layout_id)->first();
    }

    public function getLastState($layout_id)
    {
        return $this->states()->current()->forLayout($layout_id)->orderBy('id', 'desc')->first();
    }

    public function createNewState($layout_id)
    {
        $this->states()->where('layout_id', $layout_id)->update([
            'active' => 0
        ]);

        return $this->states()->create([
            'user_id' => auth()->id(),
            'layout_id' => $layout_id
        ]);
    }

    public function friendlyName(): Attribute
    {
        $name = $this->name;
        if (config('app.debug_tour')) {
            $name .= " (surface_{$this->id})";
        }

        return Attribute::make(
            get: fn() => $name
        );
    }

    public function spots()
    {
        return $this->belongsToMany(Spot::class);
    }

    public function tour()
    {
        return $this->belongsTo(Tour::class)->withoutGlobalScope('forCurrentCompany');
    }

    public function getStateThumbnail($state, $tour_is_shared = false, $has_model = 0)
    {
        // if the tour is shared tour, and no state present,
        // we will show blank surface

        if ($tour_is_shared && !$state){
            return '';
        }

        // A version with no artworks is an empty wall, same as no version at all.
        // Checked by artworks (not media) so versions emptied before the fix, which
        // still have an old hotspot.png, also show an empty wall.
        $state_is_empty = $state && ! $state->artworks()->exists();

        if ($tour_is_shared && $state_is_empty) {
            return '';
        }

        if ($has_model === 0)  {
            if (!$state || $state_is_empty){
                return asset('images/defaults/no-artwork.png');
            }
            return $state->getFirstMediaUrl('hotspot');
        }
        // return asset('images/defaults/no-artwork.png');
        return null;
        
    }

    public function addActivity($action)
    {
        $actions = [
            'renamed' => 'Surface renamed',
        ];

        $activity = $actions[$action];

        Activity::create([
            'user_id' => auth()->id(),
            'tour_id' => $this->tour_id,
            'activity' => $activity,
            'url' => route('surfaces.show', $this->id, false)
        ]);
    }
}
