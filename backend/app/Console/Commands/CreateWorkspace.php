<?php

namespace App\Console\Commands;

use App\Enums\WorkspaceRole;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Console\Attributes\AsCommand;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

#[AsCommand(name: 'workspace:create', description: 'Create a workspace together with its owner')]
class CreateWorkspace extends Command
{
    protected $signature = 'workspace:create
        {name : Workspace name (max 50 characters)}
        {owner-email : Login email of the owner}
        {--owner-name= : Display name of the owner (default: Owner)}
        {--password= : Owner password; asked for interactively when omitted}';

    public function handle(): int
    {
        $password = $this->option('password') ?? ($this->input->isInteractive() ? $this->secret('Owner password') : null);

        $data = [
            'name' => $this->argument('name'),
            'email' => Str::lower((string) $this->argument('owner-email')),
            'owner_name' => $this->option('owner-name') ?? 'Owner',
            'password' => $password,
        ];

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:50'],
            'email' => ['required', 'email', 'max:255', Rule::unique('workspace_members', 'email')->whereNull('deleted_at')],
            'owner_name' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string', 'max:255', Password::min(config('chat.password_min_length'))],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $workspace = DB::transaction(function () use ($data) {
            $workspace = Workspace::create(['name' => $data['name'], 'slug' => $this->uniqueSlug($data['name'])]);

            WorkspaceMember::create([
                'workspace_id' => $workspace->id,
                'name' => $data['owner_name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'role' => WorkspaceRole::Owner,
            ]);

            return $workspace;
        });

        $this->info("Workspace \"{$workspace->name}\" ({$workspace->slug}) created. Owner: {$data['email']}");

        return self::SUCCESS;
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::limit(Str::slug($name) ?: 'workspace', 50, '');
        $slug = $base;

        while (Workspace::where('slug', $slug)->exists()) {
            $slug = $base.'-'.Str::lower(Str::random(6));
        }

        return $slug;
    }
}
