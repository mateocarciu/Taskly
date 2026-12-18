<?php

use App\Models\Task;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attachments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->morphs('attachable'); // attachable_type + attachable_id (unsignedBigInteger) + composite index
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('path');
            $table->string('filename');
            $table->string('mime_type');
            $table->unsignedBigInteger('size');
            $table->timestamps();
        });

        // Migrate the existing task_attachments rows
        DB::table('task_attachments')->orderBy('created_at')->chunk(100, function ($rows) {
            $data = [];
            foreach ($rows as $row) {
                $data[] = [
                    'id' => $row->id,
                    'attachable_type' => Task::class,
                    'attachable_id' => $row->task_id,
                    'user_id' => $row->user_id,
                    'path' => $row->path,
                    'filename' => $row->filename,
                    'mime_type' => $row->mime_type,
                    'size' => $row->size,
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                ];
            }
            if (! empty($data)) {
                DB::table('attachments')->insert($data);
            }
        });

        Schema::dropIfExists('task_attachments');
    }

    public function down(): void
    {
        Schema::create('task_attachments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('filename');
            $table->string('mime_type');
            $table->unsignedBigInteger('size');
            $table->timestamps();
        });

        // Restore the rows from attachments
        DB::table('attachments')
            ->where('attachable_type', Task::class)
            ->orderBy('created_at')
            ->chunk(100, function ($rows) {
                $data = [];
                foreach ($rows as $row) {
                    $teamId = DB::table('tasks')->where('id', $row->attachable_id)->value('team_id');
                    $data[] = [
                        'id' => $row->id,
                        'team_id' => $teamId,
                        'task_id' => $row->attachable_id,
                        'user_id' => $row->user_id,
                        'path' => $row->path,
                        'filename' => $row->filename,
                        'mime_type' => $row->mime_type,
                        'size' => $row->size,
                        'created_at' => $row->created_at,
                        'updated_at' => $row->updated_at,
                    ];
                }
                if (! empty($data)) {
                    DB::table('task_attachments')->insert($data);
                }
            });

        Schema::dropIfExists('attachments');
    }
};
