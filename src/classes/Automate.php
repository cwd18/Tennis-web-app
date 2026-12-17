<?php

declare(strict_types=1);

namespace TennisApp;

class Automate
{
    public const EMAIL_INVITATION = 0;
    public const EMAIL_BOOKING = 1;
    public const EMAIL_UPDATE = 2;
    public const EMAIL_DROPOUT = 3;
    public const EMAIL_CANCEL = 4;
    public const EMAIL_NOW_PLAYING = 5;

    public function runAutomation(Model $m)
    {
        // Called to run automated tasks
        $eventLog = $m->getEventLog();

        $todayWeekday = date('N') - 1; // 0 for Monday, 6 for Sunday
        $eventLog->write("Day $todayWeekday automation starting");

        $seriesList = $m->getSeriesList()->getAllSeries();

        foreach ($seriesList as $series) {
            $seriesId = $series['Seriesid'];
            $s = $m->getSeries($seriesId);
            $eventLog->write(sprintf("Processing series %s (%s)", $seriesId, $series['description']));
            $s->ensure2FutureFixtures();
            $s->deletePastFixtures();
            if ($series['AutoEmail']) {
                $fixtureId = $s->getFixtureNumDaysAhead(8);
                if ($fixtureId != 0) {
                    $eventLog->write("Checking invitation or closure notice for series $seriesId, fixture $fixtureId");
                    $this->sendEmails($m, $fixtureId, Automate::EMAIL_INVITATION);
                }
                $fixtureId = $s->getFixtureNumDaysAhead(7);
                if ($fixtureId != 0) {
                    $eventLog->write("Checking court booking emails for series $seriesId, fixture $fixtureId");
                    $this->sendEmails($m, $fixtureId, Automate::EMAIL_BOOKING);
                }
                $fixtureId = $s->getFixtureNumDaysAhead(2);
                if ($fixtureId != 0) {
                    $eventLog->write("Checking update emails for series $seriesId, fixture $fixtureId");
                    $this->sendEmails($m, $fixtureId, Automate::EMAIL_UPDATE);
                }
                $fixtureId = $s->getFixtureNumDaysAhead(2);
                if ($fixtureId != 0) {
                    $eventLog->write("Checking cancel emails for series $seriesId, fixture $fixtureId");
                    $this->sendEmails($m, $fixtureId, Automate::EMAIL_CANCEL);
                }
            }
        }
        $eventLog->write("Day $todayWeekday automation completed");
    }


    public function sendEmails(Model $m, int $fixtureId, int $emailType, $args = NULL)
    {
        $m->db->withFixtureLock($fixtureId, function () use ($m, $fixtureId, $emailType, $args) {
            $f = $m->getFixture($fixtureId);
            if ($f->getBasicFixtureData()['Skipped']) {
                if ($emailType === self::EMAIL_INVITATION) {
                    $this->sendSkipNotices($m, $f);
                }
                return;
            }
            $this->sendRegularEmails($m, $f, $emailType, $args);
        });
    }

    // Caller holds the fixture lock. Record each delivery before attempting the next.
    public function sendSkipNotices(Model $m, Fixture $f): void
    {
        $base = $f->getBasicFixtureData();
        $date = date('l j F', strtotime($base['FixtureDate']));
        $subject = "No tennis on $date";
        $body = "Our tennis session on $date won't take place.";
        if ($base['SkipReason'] !== '') {
            $body .= " " . $base['SkipReason'];
        }
        $body .= "\n\nYou won't need to book a court this week."
            . "\n\nIf you've already said you can play, there's no need to change your reply.";
        foreach ($f->pendingSkipRecipients() as $recipient) {
            $m->getEmail()->sendEmail($base['OwnerEmail'], $recipient['EmailAddress'], $subject,
                nl2br(htmlspecialchars($body, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')), $body, '', (int)$base['Seriesid']);
            $f->markSkipNoticeSent((int)$recipient['Userid']);
        }
    }

    private function sendRegularEmails(Model $m, Fixture $f, int $emailType, $args): void
    {
        $server = $m->getServer();
        $base = $f->getBasicFixtureData();
        $tokens = $m->getTokens();
        $e = $m->getEmail();
        $twig = $m->getTwig();
        $replyTo = $base['OwnerEmail'];

        if ($emailType == Automate::EMAIL_DROPOUT) {
            $subject = sprintf(
                "%s %s dropped out",
                $args['FirstName'],
                $args['LastName']
            );
            $altmessage = sprintf(
                "%s %s has dropped out of tennis for %s",
                $args['FirstName'],
                $args['LastName'],
                $base['shortDate']
            );
            $message = "<!DOCTYPE html><html><body><p>$altmessage</p></body></html>";
            $e->sendEmail(
                $replyTo,
                $base['OwnerEmail'],
                $subject,
                $message,
                $altmessage,
                $args['EmailAddress'],
                (int)$base['Seriesid']
            );
            return;
        }
        if ($emailType == Automate::EMAIL_NOW_PLAYING) {
            $subject = sprintf(
                "%s %s now wants to play",
                $args['FirstName'],
                $args['LastName']
            );
            $altmessage = sprintf(
                "%s %s now wants to play on %s",
                $args['FirstName'],
                $args['LastName'],
                $base['shortDate']
            );
            $message = "<!DOCTYPE html><html><body><p>$altmessage</p></body></html>";
            $e->sendEmail(
                $replyTo,
                $base['OwnerEmail'],
                $subject,
                $message,
                $altmessage,
                $args['EmailAddress'],
                (int)$base['Seriesid']
            );
            return;
        }
        if ($emailType == Automate::EMAIL_INVITATION) {
            $recipients = $f->getWannaPlayRecipients();
            $subject = "Tennis " . $base['shortDate'];
            $twigFile = 'emailWannaPlay.html';
        } else if ($emailType == Automate::EMAIL_BOOKING) {
            $recipients = $f->getBookingRequestRecipients();
            $subject = "Book a court for " . $base['shortDate'];
            $twigFile = 'emailBookingBase.html';
            $base['requests'] = $f->getBookings('Request');
        } else if ($emailType == Automate::EMAIL_UPDATE) {
            $recipients = $f->getUpdateRecipients();
            $subject = "Tennis " . $base['shortDate'] . " update";
            $twigFile = 'emailUpdate.html';
        } else if ($emailType == Automate::EMAIL_CANCEL) {
            $recipients = $f->getCancelRecipients();
            $subject = "Cancel your court for " . $base['shortDate'];
            $twigFile = 'emailCancel.html';
        } else {
            throw new \Exception("Unknown email type");
        }
        foreach ($recipients as &$recipient) {
            $recipient['Token'] = $tokens->getOrCreateToken($recipient['Userid'], 'User', $base['Seriesid']);
        }
        unset($recipient); // Release the reference before iterating again.
        foreach ($recipients as $to) {
            $message = $twig->render($twigFile, [
                'altmessage' => false,
                'base' => $base,
                'to' => $to,
                'server' => $server
            ]);
            $altmessage = $twig->render($twigFile, [
                'altmessage' => true,
                'base' => $base,
                'to' => $to,
                'server' => $server
            ]);
            $altmessage = str_replace(['</tr><tr>', '</thead><thead>'], "\n", $altmessage);
            $altmessage = str_replace(['</td><td>', '</th><th>'], "\t", $altmessage);
            $altmessage = strip_tags($altmessage);
            $e->sendEmail($replyTo, $to['EmailAddress'], $subject, $message, $altmessage, '', (int)$base['Seriesid']);
        }
        if ($emailType == Automate::EMAIL_CANCEL) {
            // Mark these bookings 'Cancelled' so the same cancel email is never sent twice
            $f->markCancelEmailsSent();
        }
    }
}
