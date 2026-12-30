{{ trans('plugins/rush-care::auth.code.mail_line1', ['code' => $code]) }}

{{ trans('plugins/rush-care::auth.code.mail_line2', ['minutes' => $minutes]) }}

{{ trans('plugins/rush-care::auth.code.mail_device', ['device' => $device, 'time' => $time]) }}

{{ trans('plugins/rush-care::auth.code.mail_not_you') }}
