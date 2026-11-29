<?php

namespace App\Enums;

enum OtpPurpose: string
{
    case Login = 'login';
    case PhoneCurrent = 'phone_current';
    case PhoneNew = 'phone_new';
}
