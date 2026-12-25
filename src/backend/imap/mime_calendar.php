<?php
/***********************************************
* File      :   mime_calendar.php
* Project   :   Z-Push
* Descr     :   Functions for using within the IMAP backend
*
* Created   :   2015
*
* Copyright 2015 - 2016 Zarafa Deutschland GmbH
*
* This program is free software: you can redistribute it and/or modify
* it under the terms of the GNU Affero General Public License, version 3,
* as published by the Free Software Foundation.
*
* This program is distributed in the hope that it will be useful,
* but WITHOUT ANY WARRANTY; without even the implied warranty of
* MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
* GNU Affero General Public License for more details.
*
* You should have received a copy of the GNU Affero General Public License
* along with this program.  If not, see <http://www.gnu.org/licenses/>.
*
* Consult LICENSE file for details
************************************************/

/**
 * Kairos: only the person's own answer may change their calendar. Reading or syncing an
 * email never does, because Z-Push can't tell a genuine cancellation or reply from a forged one.
 * The calendar app applies genuine ones after the mail server's sender checks.
 */
function save_answered_meeting($data, $uid, $emailaddress, $partstat) {
    $caldav = new BackendCalDAV();
    if (!$caldav->Logon(Request::GetAuthUser(), Request::GetAuthDomain(), Request::GetAuthPassword())) {
        ZLog::Write(LOGLEVEL_ERROR, "BackendIMAP->save_answered_meeting(): Error connecting with BackendCalDAV");
        return false;
    }
    $events = $uid === false ? array() : $caldav->FindCalendar($uid);
    if (count($events) == 1) {
        // Already in the calendar (a colleague's invitation): change this person's answer, nothing else.
        $ical = new iCalComponent();
        $ical->ParseFrom($events[0]["data"]);
        $ical->SetCPParameterValue("VEVENT", "ATTENDEE", "PARTSTAT", $partstat, sprintf("MAILTO:%s", $emailaddress));
        $etag = $caldav->CreateUpdateCalendar($ical->Render(), $events[0]["href"], $events[0]["etag"]);
    }
    elseif ($partstat != "DECLINED") {
        $etag = $caldav->CreateUpdateCalendar($data);
    }
    else {
        $etag = true;
    }
    $caldav->Logoff();
    return $etag;
}

/**
 * Kairos: ActiveSync carries an event's id in this wrapper (MS-ASEMAIL GlobalObjId). Sent bare,
 * the phone scrambles it, and its answer no longer matches the organiser's event.
 */
function globalobjid_from_uid($uid) {
    $data = "vCal-Uid" . pack("V", 1) . $uid . "\0";
    return base64_encode(hex2bin("040000008200E00074C5B7101A82E008") . str_repeat("\0", 20) . pack("V", strlen($data)) . $data);
}

/**
 * Kairos: phones email their own answer as well. When the event is in this person's calendar, the
 * calendar server is the one that answers, so note the answer there and don't send the phone's email.
 * Returns true when the calendar has dealt with it.
 */
function calendar_answers_for_phone($mime, $emailaddress) {
    if (stripos($mime, "text/calendar") === false) {
        return false;
    }
    $mobj = new Mail_mimeDecode($mime);
    $parts = array($mobj->decode(array('decode_headers' => 'utf-8', 'decode_bodies' => true, 'include_bodies' => true, 'charset' => 'utf-8')));
    for ($i = 0; $i < count($parts); $i++) {
        if (isset($parts[$i]->parts)) {
            foreach ($parts[$i]->parts as $sub)
                $parts[] = $sub;
        }
        if (!is_calendar($parts[$i])) {
            continue;
        }
        $ical = new iCalComponent();
        $ical->ParseFrom($parts[$i]->body);
        $method = $ical->GetPropertiesByPath("VCALENDAR/METHOD");
        if (count($method) == 1 && in_array(strtoupper($method[0]->Value()), array("REQUEST", "CANCEL"))) {
            return phone_invites_own_guests($ical, $parts[0]->headers, $emailaddress);
        }
        $uid = $ical->GetPropertiesByPath("VEVENT/UID");
        $partstat = meeting_answer($ical, $emailaddress);
        if (count($method) != 1 || strtoupper($method[0]->Value()) != "REPLY" || count($uid) != 1 || $partstat === false) {
            return false;
        }
        // An answer for one day of a repeating event would change every day here, so let the phone send it.
        if (count($ical->GetPropertiesByPath("VEVENT/RECURRENCE-ID")) > 0) {
            return false;
        }
        $caldav = new BackendCalDAV();
        if (!$caldav->Logon(Request::GetAuthUser(), Request::GetAuthDomain(), Request::GetAuthPassword())) {
            return false;
        }
        $events = $caldav->FindCalendar($uid[0]->Value());
        $caldav->Logoff();
        if (count($events) != 1) {
            return false;
        }
        $saved = new iCalComponent();
        $saved->ParseFrom($events[0]["data"]);
        return meeting_answer($saved, $emailaddress) === $partstat
            || (bool) save_answered_meeting("", $uid[0]->Value(), $emailaddress, $partstat);
    }
    return false;
}

/**
 * Kairos: up to version 14.1 phones also email invitations, updates and cancellations for the person's
 * own events. The calendar server sends those. Forwarding one to somebody else still works.
 */
function phone_invites_own_guests($ical, $headers, $emailaddress) {
    $organizer = $ical->GetPropertiesByPath("VEVENT/ORGANIZER");
    if (count($organizer) == 0 || strcasecmp($organizer[0]->Value(), "mailto:" . $emailaddress) != 0) {
        return false;
    }
    $guests = array();
    foreach ($ical->GetPropertiesByPath("VEVENT/ATTENDEE") as $guest) {
        $guests[] = strtolower(preg_replace('/^mailto:/i', "", $guest->Value()));
    }
    $to = "";
    foreach (array("to", "cc", "bcc") as $name) {
        $to .= isset($headers[$name]) ? "," . (is_array($headers[$name]) ? implode(",", $headers[$name]) : $headers[$name]) : "";
    }
    preg_match_all('/[^\s<>,;"]+@[^\s<>,;"]+/', strtolower($to), $found);
    return count($found[0]) > 0 && count(array_diff($found[0], $guests)) == 0;
}

function meeting_answer($ical, $emailaddress) {
    foreach ($ical->GetPropertiesByPath("VEVENT/ATTENDEE") as $attendee) {
        if (strcasecmp($attendee->Value(), "mailto:" . $emailaddress) == 0) {
            $params = array_change_key_case($attendee->Parameters(), CASE_UPPER);
            return isset($params["PARTSTAT"]) ? strtoupper($params["PARTSTAT"]) : "NEEDS-ACTION";
        }
    }
    return false;
}

/**
 * Detect if one message has one VCALENDAR part
 *
 * @param Mail_mimeDecode $message
 * @return boolean
 */
function has_calendar_object($message) {
    if (is_calendar($message)) {
        return true;
    }
    else {
        if(isset($message->parts)) {
            for ($i = 0; $i < count($message->parts); $i++) {
                if (is_calendar($message->parts[$i])) {
                    return true;
                }
            }
        }
    }

    return false;
}


/**
 * Detect if the message-part is VCALENDAR
 * Content-Type: text/calendar;
 *
 * @param Mail_mimeDecode $message
 * @return boolean
 */
function is_calendar($message) {
    return isset($message->ctype_primary) && isset($message->ctype_secondary) && $message->ctype_primary == "text" && $message->ctype_secondary == "calendar";
}


/**
 * Converts a text/calendar part into SyncMeetingRequest
 * This is called on received messages, it's not called for events generated from the mobile
 *
 * @param $part             MIME part
 * @param $output           SyncMail object
 * @param $is_sent_folder   boolean
 */
function parse_meeting_calendar($part, &$output, $is_sent_folder) {
    $ical = new iCalComponent();
    $ical->ParseFrom($part->body);
    ZLog::Write(LOGLEVEL_WBXML, sprintf("BackendIMAP->parse_meeting_calendar(): %s", $part->body));

    // Get UID
    $uid = false;
    $props = $ical->GetPropertiesByPath("VEVENT/UID");
    if (count($props) > 0) {
        $uid = $props[0]->Value();
    }

    $method = false;
    $props = $ical->GetPropertiesByPath("VCALENDAR/METHOD");
    if (count($props) > 0) {
        $method = strtolower($props[0]->Value());
        ZLog::Write(LOGLEVEL_DEBUG, sprintf("BackendIMAP->parse_meeting_calendar(): Using method from vcalendar object: %s", $method));
    }
    else {
        if (isset($part->ctype_parameters["method"])) {
            $method = strtolower($part->ctype_parameters["method"]);
            ZLog::Write(LOGLEVEL_DEBUG, sprintf("BackendIMAP->parse_meeting_calendar(): Using method from mime part object: %s", $method));
        }
    }

    if ($method === false) {
        ZLog::Write(LOGLEVEL_WARN, sprintf("BackendIMAP->parse_meeting_calendar() - No method header, please report it to the developers"));
        $output->messageclass = "IPM.Appointment";
    }
    else {
        switch ($method) {
            case "cancel":
                $output->messageclass = "IPM.Schedule.Meeting.Canceled";
                ZLog::Write(LOGLEVEL_DEBUG, "BackendIMAP->parse_meeting_calendar(): Event canceled");
                break;
            case "declinecounter":
                ZLog::Write(LOGLEVEL_DEBUG, "BackendIMAP->parse_meeting_calendar(): Declining a counter is not implemented.");
            case "counter":
                ZLog::Write(LOGLEVEL_DEBUG, "BackendIMAP->parse_meeting_calendar(): Counter received");
                $output->messageclass = "IPM.Schedule.Meeting.Resp.Tent";
                break;
            case "reply":
                ZLog::Write(LOGLEVEL_DEBUG, "BackendIMAP->parse_meeting_calendar(): Reply received");
                $props = $ical->GetPropertiesByPath('VEVENT/ATTENDEE');

                for ($i = 0; $i < count($props); $i++) {
                    $mailto = $props[$i]->Value();
                    $props_params = $props[$i]->Parameters();
                    $status = strtolower($props_params["PARTSTAT"]);
                    {
                        // Shows the answer on the phone. The calendar is not touched.
                        switch ($status) {
                            case "accepted":
                                $output->messageclass = "IPM.Schedule.Meeting.Resp.Pos";
                                ZLog::Write(LOGLEVEL_DEBUG, "BackendIMAP->parse_meeting_calendar(): Attendee answered -> accepted");
                                break;
                            case "needs-action":
                                $output->messageclass = "IPM.Schedule.Meeting.Resp.Tent";
                                ZLog::Write(LOGLEVEL_DEBUG, "BackendIMAP->parse_meeting_calendar(): Attendee answered -> needs-action");
                                break;
                            case "tentative":
                                $output->messageclass = "IPM.Schedule.Meeting.Resp.Tent";
                                ZLog::Write(LOGLEVEL_DEBUG, "BackendIMAP->parse_meeting_calendar(): Attendee answered -> tentative");
                                break;
                            case "declined":
                                $output->messageclass = "IPM.Schedule.Meeting.Resp.Neg";
                                ZLog::Write(LOGLEVEL_DEBUG, "BackendIMAP->parse_meeting_calendar(): Attendee answered -> declined");
                                break;
                            default:
                                ZLog::Write(LOGLEVEL_WARN, sprintf("BackendIMAP->parse_meeting_calendar() - Unknown reply status <%s>, please report it to the developers", $status));
                                $output->messageclass = "IPM.Appointment";
                                break;
                        }
                    }
                }
                $output->meetingrequest->disallownewtimeproposal = "1";
                break;
            case "request":
                $output->messageclass = "IPM.Schedule.Meeting.Request";
                ZLog::Write(LOGLEVEL_DEBUG, "BackendIMAP->parse_meeting_calendar(): New request");
                // New meeting, we don't create it now, because we need to confirm it first, but if we don't create it we won't see it in the calendar
                break;
            case "add":
                 ZLog::Write(LOGLEVEL_DEBUG, "BackendIMAP->parse_meeting_calendar(): Add method is not implemented.");
                $output->messageclass = "IPM.Appointment";
                break;
            case "publish":
                ZLog::Write(LOGLEVEL_DEBUG, "BackendIMAP->parse_meeting_calendar(): Publish method is not a meeting request.");
                $output->messageclass = "IPM.Appointment";
                break;
            default:
                ZLog::Write(LOGLEVEL_WARN, sprintf("BackendIMAP->parse_meeting_calendar() - Unknown method <%s>, please report it to the developers", $method));
                $output->messageclass = "IPM.Appointment";
                break;
        }
    }

    $props = $ical->GetPropertiesByPath('VEVENT/DTSTAMP');
    if (count($props) == 1) {
        $output->meetingrequest->dtstamp = TimezoneUtil::MakeUTCDate($props[0]->Value());
    }
    $props = $ical->GetPropertiesByPath('VEVENT/UID');
    if (count($props) == 1) {
        $output->meetingrequest->globalobjid = globalobjid_from_uid($props[0]->Value());
    }
    $props = $ical->GetPropertiesByPath('VEVENT/DTSTART');
    if (count($props) == 1) {
        $output->meetingrequest->starttime = TimezoneUtil::MakeUTCDate($props[0]->Value());
        if (strlen($props[0]->Value()) == 8) {
            $output->meetingrequest->alldayevent = 1;
        }
    }
    $props = $ical->GetPropertiesByPath('VEVENT/DTEND');
    if (count($props) == 1) {
        $output->meetingrequest->endtime = TimezoneUtil::MakeUTCDate($props[0]->Value());
        if (strlen($props[0]->Value()) == 8) {
            $output->meetingrequest->alldayevent = 1;
        }
    }
    $props = $ical->GetPropertiesByPath('VEVENT/ORGANIZER');
    if (count($props) == 1) {
        $output->meetingrequest->organizer = str_ireplace("MAILTO:", "", $props[0]->Value());
    }
    $props = $ical->GetPropertiesByPath('VEVENT/LOCATION');
    if (count($props) == 1) {
        $output->meetingrequest->location = $props[0]->Value();
    }
    $props = $ical->GetPropertiesByPath('VEVENT/CLASS');
    if (count($props) == 1) {
        switch ($props[0]->Value()) {
            case "PUBLIC":
                $output->meetingrequest->sensitivity = "0";
                break;
            case "PRIVATE":
                $output->meetingrequest->sensitivity = "2";
                break;
            case "CONFIDENTIAL":
                $output->meetingrequest->sensitivity = "3";
                break;
            default:
                ZLog::Write(LOGLEVEL_DEBUG, sprintf("BackendIMAP->parse_meeting_calendar() - Unknown VEVENT/CLASS '%s'. Using 0", $props[0]->Value()));
                $output->meetingrequest->sensitivity = "0";
                break;
        }
    }
    else {
        ZLog::Write(LOGLEVEL_DEBUG, "BackendIMAP->parse_meeting_calendar() - No sensitivity class. Using 0");
        $output->meetingrequest->sensitivity = "0";
    }

    // Get $tz from first timezone
    $props = $ical->GetPropertiesByPath('VTIMEZONE/TZID');
    if (count($props) > 0) {
        // TimeZones shouldn't have dots
        $tzname = str_replace(".", "", $props[0]->Value());
        $tz = TimezoneUtil::GetFullTZFromTZName($tzname);
    }
    else {
        $tz = TimezoneUtil::GetFullTZ();
    }
    $output->meetingrequest->timezone = base64_encode(TimezoneUtil::GetSyncBlobFromTZ($tz));

    // guess instancetype by checking for recurrence rules or ids
    if (count($ical->GetPropertiesByPath('VEVENT/RRULE')) == 1) {
        $output->meetingrequest->instancetype = 1;
    }
    elseif (count($ical->GetPropertiesByPath('VEVENT/RECURRENCE-ID')) == 1) {
        $output->meetingrequest->instancetype = 2;
    }
    else {
        $output->meetingrequest->instancetype = 0;
    }

    $output->meetingrequest->responserequested = 1;

    // get intended busystatus
    $props = $ical->GetPropertiesByPath('VEVENT/X-MICROSOFT-CDO-INTENDEDSTATUS');
    if (count($props) == 1) {
        switch ($props[0]->Value()) {
            case "FREE":
                $output->meetingrequest->busystatus = "0";
                break;
            case "TENTATIVE":
                $output->meetingrequest->busystatus = "1";
                break;
            case "BUSY":
                $output->meetingrequest->busystatus = "2";
                break;
            case "OOF":
                $output->meetingrequest->busystatus = "3";
                break;
        }
    }
    elseif (count($props = $ical->GetPropertiesByPath('VEVENT/TRANSP')) == 1) {
        switch ($props[0]->Value()) {
            case "TRANSPARENT":
                $output->meetingrequest->busystatus = "0";
                break;
            case "OPAQUE":
                $output->meetingrequest->busystatus = "2";
                break;
        }
    }
    else {
        $output->meetingrequest->busystatus = 2;
    }

    // is counter allowed
    $props = $ical->GetPropertiesByPath('VEVENT/X-MICROSOFT-DISALLOW-COUNTER');
    if (count($props) > 0) {
        switch ($props[0]->Value()) {
            case "TRUE":
                $output->meetingrequest->disallownewtimeproposal = "1";
                break;
            case "FALSE":
                $output->meetingrequest->disallownewtimeproposal = "0";
                break;
        }
    }

    // use reminder with smallest interval
    $props = $ical->GetPropertiesByPath('VEVENT/VALARM/TRIGGER');
    if (count($props) > 0) {
        foreach ($props as $vAlarmTrigger) {
            $vAlarmTriggerValue = $vAlarmTrigger->Value();
            if ($vAlarmTriggerValue[0] == "-") {
                $reminderSeconds = new DateInterval(substr($vAlarmTriggerValue, 1));
                $reminderSeconds = $reminderSeconds->format("%s") + $reminderSeconds->format("%i") * 60 + $reminderSeconds->format("%h") * 3600 + $reminderSeconds->format("%d") * 86400;
                if (!isset($output->meetingrequest->reminderSeconds) || $output->meetingrequest->reminder > $reminderSeconds) {
                    $output->meetingrequest->reminder = $reminderSeconds;
                }
            }
        }
    }

}



/**
 * Modify a text/calendar part to transform it in a reply
 *
 * @param $part             MIME part
 * @param $response         Response numeric value
 * @param $condition_value  string
 * @return string MIME text/calendar
 */
function reply_meeting_calendar($part, $response, $emailaddress) {
    $status_attendee = "ACCEPTED"; // 1 or default is ACCEPTED
    $status_event = "CONFIRMED";
    switch ($response) {
        case 1:
            $status_attendee = "ACCEPTED";
            $status_event = "CONFIRMED";
            break;
        case 2:
            $status_attendee = $status_event = "TENTATIVE";
            break;
        case 3:
            // We won't hit this case ever, because we won't create an event if we are rejecting it
            $status_attendee = "DECLINED";
            $status_event = "CANCELLED";
            break;
    }

    $ical = new iCalComponent();
    $ical->ParseFrom($part->body);

    $ical->SetPValue("METHOD", "REPLY");
    $ical->SetCPParameterValue("VEVENT", "STATUS", $status_event, null);
    // Update my information as attendee, but only mine
    $ical->SetCPParameterValue("VEVENT", "ATTENDEE", "PARTSTAT", $status_attendee, sprintf("MAILTO:%s", $emailaddress));
    $ical->SetCPParameterValue("VEVENT", "ATTENDEE", "RSVP", null, sprintf("MAILTO:%s", $emailaddress));

    return $ical->Render();
}
