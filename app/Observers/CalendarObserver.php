<?php

namespace App\Observers;

use App\Models\Calendar;

class CalendarObserver
{
    /**
     * The owner becomes a member of their calendar with the owner role.
     */
    public function created(Calendar $calendar): void
    {
        $calendar->members()->syncWithoutDetaching([
            $calendar->owner_id => ['role' => 'owner'],
        ]);
    }
}
