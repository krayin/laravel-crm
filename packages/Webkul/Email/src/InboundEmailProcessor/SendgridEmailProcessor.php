<?php

namespace Webkul\Email\InboundEmailProcessor;

use Webkul\Email\Helpers\HtmlFilter;
use Webkul\Email\Helpers\Parser;
use Webkul\Email\InboundEmailProcessor\Contracts\InboundEmailProcessor;
use Webkul\Email\Repositories\AttachmentRepository;
use Webkul\Email\Repositories\EmailRepository;

class SendgridEmailProcessor implements InboundEmailProcessor
{
    /**
     * Create a new repository instance.
     *
     * @return void
     */
    public function __construct(
        protected EmailRepository $emailRepository,
        protected AttachmentRepository $attachmentRepository,
        protected Parser $emailParser,
        protected HtmlFilter $htmlFilter
    ) {}

    /**
     * Process messages from all folders.
     */
    public function processMessagesFromAllFolders()
    {
        /**
         * SendGrid's Inbound Parse is a specialized tool for developers to handle incoming emails in
         * their applications, but it doesn't replace the full functionality of IMAP for typical
         * email client usage. Thats why we can't process the messages.
         */
        throw new \Exception('Currently bulk processing is not supported for Sendgrid.');
    }

    /**
     * Process the inbound email.
     */
    public function processMessage($message = null): void
    {
        $this->emailParser->setText($message);

        $email = $this->emailRepository->findOneWhere(['message_id' => $messageID = $this->emailParser->getHeader('message-id')]);

        if ($email) {
            return;
        }

        $headers = [
            'from' => $this->emailParser->parseEmailAddress('from'),
            'sender' => $this->emailParser->parseEmailAddress('sender'),
            'reply_to' => $this->emailParser->parseEmailAddress('to'),
            'cc' => $this->emailParser->parseEmailAddress('cc'),
            'bcc' => $this->emailParser->parseEmailAddress('bcc'),
            'subject' => $this->emailParser->getHeader('subject'),
            'name' => $this->emailParser->parseSenderName(),
            'source' => 'email',
            'user_type' => 'person',
            'message_id' => $messageID ?? bin2hex(random_bytes(16)).'@'.config('mail.domain'),
            'reference_ids' => htmlspecialchars_decode($this->emailParser->getHeader('references')),
            'in_reply_to' => htmlspecialchars_decode($this->emailParser->getHeader('in-reply-to')),
        ];

        foreach ($headers['reply_to'] as $to) {
            if ($email = $this->emailRepository->findOneWhere(['message_id' => $to])) {
                break;
            }
        }

        if (! isset($email) && $headers['in_reply_to']) {
            $email = $this->emailRepository->findOneWhere(['message_id' => $headers['in_reply_to']]);

            if (! $email) {
                $email = $this->emailRepository->getModel()->newQuery()->whereJsonContains('reference_ids', $headers['in_reply_to'])->first();
            }
        }

        if (! isset($email) && $headers['reference_ids']) {
            $referenceIds = explode(' ', $headers['reference_ids']);

            foreach ($referenceIds as $referenceId) {
                if ($email = $this->emailRepository->getModel()->newQuery()->whereJsonContains('reference_ids', $referenceId)->first()) {
                    break;
                }
            }
        }

        if (isset($email) && ! $this->emailRepository->hasThreadParticipant($email, $headers['from'])) {
            $email = null;
        }

        if (! $reply = $this->emailParser->getMessageBody('text')) {
            $reply = $this->emailParser->getTextMessageBody();
        }

        if (! isset($email)) {
            $email = $this->emailRepository->create(array_merge($headers, [
                'folders' => ['inbox'],
                /**
                 * Filtered on the way in, as a threaded reply already is: the body arrives from
                 * outside and the two branches store the same thing, so leaving one of them raw
                 * made the record's safety depend on which branch happened to handle it.
                 */
                'reply' => $this->htmlFilter->process($reply, ''),
                'unique_id' => bin2hex(random_bytes(16)).'@'.config('mail.domain'),
                'reference_ids' => [$headers['message_id']],
                'user_type' => 'person',
            ]));

            $this->attachmentRepository->uploadAttachments($email, [
                'source' => 'email',
                'attachments' => $this->emailParser->getAttachments(),
            ]);
        } else {
            $email = $this->emailRepository->findThreadRoot($email);

            $parentEmail = $this->emailRepository->update([
                'folders' => array_unique(array_merge($email->folders, ['inbox'])),
                'reference_ids' => array_merge($email->reference_ids ?? [], [$headers['message_id']]),
            ], $email->id);

            $email = $this->emailRepository->create(array_merge($headers, [
                'reply' => $this->htmlFilter->process($reply, ''),
                'parent_id' => $parentEmail->id,
                'user_type' => 'person',
            ]));

            $this->attachmentRepository->uploadAttachments($email, [
                'source' => 'email',
                'attachments' => $this->emailParser->getAttachments(),
            ]);
        }
    }
}
