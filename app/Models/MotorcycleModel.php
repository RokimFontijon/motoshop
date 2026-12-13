<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A model in the catalog, for example "Honda Click 125". */
class MotorcycleModel extends Model
{
    protected $fillable = ['brand', 'name', 'engine_cc'];

    public function motorcycles(): HasMany
    {
        return $this->hasMany(Motorcycle::class);
    }

    /** The service intervals (km / months) the manufacturer recommends for this model. */
    public function serviceIntervals(): HasMany
    {
        return $this->hasMany(ServiceInterval::class);
    }

    /**
     * Adds a model that is not in the catalog yet, with the standard service
     * intervals of its type (scooter or manual) from database/seeders/data/catalog.php.
     * Without intervals, the system could not estimate its next service.
     */
    public static function createWithDefaultIntervals(array $data, string $type): self
    {
        $catalog = require database_path('seeders/data/catalog.php');
        $model = self::create($data);

        foreach ($catalog['intervals'][$type] as $serviceName => [$km, $months]) {
            $serviceType = ServiceType::firstOrCreate(['name' => $serviceName]);
            $model->serviceIntervals()->create([
                'service_type_id' => $serviceType->id,
                'interval_km' => $km,
                'interval_months' => $months,
            ]);
        }

        return $model;
    }

    /** "Honda Click 125" */
    public function label(): string
    {
        return $this->brand.' '.$this->name;
    }
}