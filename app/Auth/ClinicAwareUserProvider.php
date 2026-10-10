<?php

namespace App\Auth;

use App\Models\User;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Contracts\Support\Arrayable;

class ClinicAwareUserProvider extends EloquentUserProvider
{
    public function __construct(Hasher $hasher, string $model)
    {
        parent::__construct($hasher, $model);
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    public function retrieveByCredentials(array $credentials): ?Authenticatable
    {
        if ($this->model !== User::class) {
            return parent::retrieveByCredentials($credentials);
        }

        $query = $this->newModelQuery()->withoutGlobalScope('clinic');

        foreach ($credentials as $key => $value) {
            if (str_contains($key, 'password')) {
                continue;
            }

            if (is_array($value) || $value instanceof Arrayable) {
                $query->whereIn($key, $value);
            } else {
                $query->where($key, $value);
            }
        }

        $user = $query->first();

        return $user instanceof Authenticatable ? $user : null;
    }

    public function retrieveById($identifier): ?Authenticatable
    {
        $model = $this->createModel();

        if ($model instanceof User) {
            $user = $this->newModelQuery()
                ->withoutGlobalScope('clinic')
                ->where($model->getAuthIdentifierName(), $identifier)
                ->first();

            return $user instanceof Authenticatable ? $user : null;
        }

        return parent::retrieveById($identifier);
    }
}
