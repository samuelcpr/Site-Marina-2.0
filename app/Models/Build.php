<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Build extends Model
{
    protected $appends = [
        'download_urls',
    ];

    protected $fillable = [
        'build_id',
        'project_name',
        'app_env',
        'app_url',
        'db_host',
        'db_name',
        'db_user',
        'db_port',
        'sql_file',
        'zip_file',
        'env_file',
        'install_file',
        'sql_generated',
        'zip_generated',
        'env_generated',
        'install_generated',
        'error_message',
        'generated_at'
    ];

    protected $casts = [
        'sql_generated' => 'boolean',
        'zip_generated' => 'boolean',
        'env_generated' => 'boolean',
        'install_generated' => 'boolean',
        'generated_at' => 'datetime'
    ];

    public function getDownloadUrlsAttribute()
    {
        return [
            'sql' => $this->sql_file ? url('/storage/' . $this->sql_file) : null,
            'zip' => $this->zip_file ? url('/storage/' . $this->zip_file) : null,
            'env' => $this->env_file ? url('/storage/' . $this->env_file) : null,
            'install' => $this->install_file ? url('/storage/' . $this->install_file) : null,
        ];
    }

    public function isComplete()
    {
        $sqlReady = $this->sql_file ? $this->sql_generated : true;

        return $sqlReady && $this->zip_generated && $this->env_generated && $this->install_generated;
    }
}
