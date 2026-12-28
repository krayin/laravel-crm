<?php

namespace Webkul\Email\Repositories;

use Illuminate\Container\Container;
use Webkul\Core\Eloquent\Repository;
use Webkul\Email\Contracts\Email;

class EmailRepository extends Repository
{
    public function __construct(
        protected AttachmentRepository $attachmentRepository,
        Container $container
    ) {
        parent::__construct($container);
    }

    /**
     * Specify model class name.
     *
     * @return mixed
     */
    public function model()
    {
        return Email::class;
    }

    /**
     * Get the root email of the thread the given email belongs to.
     *
     * The mail list and the thread view only read one level of children, so every message of a
     * conversation has to be attached to the root, never to another reply.
     *
     * @param  Email  $email
     * @return Email
     */
    public function findThreadRoot($email)
    {
        $visitedIds = [$email->id];

        while ($email->parent_id && ! in_array($email->parent_id, $visitedIds)) {
            if (! $parent = parent::find($email->parent_id)) {
                break;
            }

            $email = $parent;

            $visitedIds[] = $email->id;
        }

        return $email;
    }

    public function hasThreadParticipant($email, array $senders): bool
    {
        $addresses = collect([$email->from, $email->reply_to, $email->cc, $email->bcc])
            ->flatten()->filter(fn ($address) => is_string($address))->map(fn ($address) => strtolower($address));

        return $addresses->intersect(array_map('strtolower', $senders))->isNotEmpty();
    }

    /**
     * Create.
     *
     * @return Email
     */
    public function create(array $data)
    {
        $uniqueId = bin2hex(random_bytes(16)).'@'.config('mail.domain');

        $referenceIds = [];

        if (isset($data['parent_id'])) {
            $parent = parent::findOrFail($data['parent_id']);

            $referenceIds = $parent->reference_ids ?? [];
        }

        $data = $this->sanitizeEmails(array_merge([
            'source' => 'web',
            'from' => config('mail.from.address'),
            'user_type' => 'admin',
            'folders' => isset($data['is_draft']) ? ['draft'] : ['outbox'],
            'unique_id' => $uniqueId,
            'message_id' => $uniqueId,
            'reference_ids' => array_merge($referenceIds, [$uniqueId]),
        ], $data));

        $email = parent::create($data);

        $this->attachmentRepository->uploadAttachments($email, $data);

        return $email;
    }

    /**
     * Update.
     *
     * @param  int  $id
     * @param  string  $attribute
     * @return Email
     */
    public function update(array $data, $id, $attribute = 'id')
    {
        return parent::update($this->sanitizeEmails($data), $id);
    }

    /**
     * Sanitize emails.
     *
     * @return array
     */
    public function sanitizeEmails(array $data)
    {
        if (isset($data['reply_to'])) {
            $data['reply_to'] = array_values(array_filter($data['reply_to']));
        }

        if (isset($data['cc'])) {
            $data['cc'] = array_values(array_filter($data['cc']));
        }

        if (isset($data['bcc'])) {
            $data['bcc'] = array_values(array_filter($data['bcc']));
        }

        return $data;
    }
}
