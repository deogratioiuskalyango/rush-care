<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('pharmaos:documents:activate')->dailyAt('00:05')->timezone('Africa/Kampala');
