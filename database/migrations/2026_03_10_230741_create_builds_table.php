<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('builds', function (Blueprint $table) {
            $table->id();
            $table->string('build_id')->unique();
            $table->string('project_name');
            $table->string('app_env');
            $table->string('app_url');
            $table->string('db_host');
            $table->string('db_name');
            $table->string('db_user');
            $table->string('db_port')->default('3306');
            $table->string('sql_file')->nullable();
            $table->string('zip_file')->nullable();
            $table->string('env_file')->nullable();
            $table->string('install_file')->nullable();
            $table->boolean('sql_generated')->default(false);
            $table->boolean('zip_generated')->default(false);
            $table->boolean('env_generated')->default(false);
            $table->boolean('install_generated')->default(false);
            $table->text('error_message')->nullable();
            $table->timestamp('generated_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('builds');
    }
};
