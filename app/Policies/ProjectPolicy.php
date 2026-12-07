<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\User;

/** Module 1: projects are private to their owner. Team roles arrive with collaboration. */
class ProjectPolicy
{
    public function view(User $user, Project $project): bool
    {
        return $project->user_id === $user->id;
    }

    public function update(User $user, Project $project): bool
    {
        return $project->user_id === $user->id;
    }

    public function delete(User $user, Project $project): bool
    {
        return $project->user_id === $user->id;
    }
}
