<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Layout extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'is_favorite' => 'boolean',
    ];

    public static function boot()
    {
        parent::boot();

        static::deleted(function(self $model) {
            $model->surfaceStates()->delete();
        });
    }

    /**
     * Only layouts whose tour is still attached to the layout's project
     * (i.e. a matching row exists in the project_tour pivot).
     * Layouts left behind after their tour was removed from the project are excluded.
     */
    public function scopeOnAttachedTour($query)
    {
        return $query->whereExists(function ($q) {
            $q->selectRaw(1)
                ->from('project_tour')
                ->whereColumn('project_tour.project_id', 'layouts.project_id')
                ->whereColumn('project_tour.tour_id', 'layouts.tour_id');
        });
    }

    public function isOnAttachedTour(): bool
    {
        return ProjectTour::where('project_id', $this->project_id)
            ->where('tour_id', $this->tour_id)
            ->exists();
    }

    public function tour()
    {
        return $this->belongsTo(Tour::class);
    }

    public function assignedTour()
    {
        $assignedTour = Tour::withoutGlobalScope('forCurrentCompany')->where('id', $this->tour_id)->first();    
        return $assignedTour;
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function photos()
    {
        return $this->hasMany(Photo::class);
    }

    public function surfaceStates()
    {
        return $this->hasMany(SurfaceState::class);
    }

    /**
     * Get artwork counts across all surfaces in this layout
     * Returns an array with artwork_id as key and count as value
     */
    public function getArtworkCounts()
    {
        $counts = [];
        
        // Only the active version of each surface is what the tour shows, so only those count.
        // Inactive versions used to be counted too, so an empty wall could show a badge
        // for an artwork that is only in an old, unused version.
        $surfaceStates = $this->surfaceStates()->where('active', 1)->with('artworks')->get();
        
        foreach ($surfaceStates as $surfaceState) {
            foreach ($surfaceState->artworks as $artwork) {
                $artworkId = $artwork->id;
                if (!isset($counts[$artworkId])) {
                    $counts[$artworkId] = 0;
                }
                $counts[$artworkId]++;
            }
        }
        
        return $counts;
    }

    /**
     * Refresh artwork counts for this layout
     * This method can be called after artwork changes to ensure counts are up to date
     */
    public function refreshArtworkCounts()
    {
        // This method can be used to trigger a refresh of artwork counts
        // For now, it just returns the current counts
        return $this->getArtworkCounts();
    }
}
