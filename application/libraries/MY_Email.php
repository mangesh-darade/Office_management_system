<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class MY_Email extends CI_Email {

    /**
     * CI leaves the SMTP connection open when a send fails, so the next email reused a dead
     * connection and printed "protocol is shutdown" warnings on the page.
     */
    protected function _send_with_smtp()
    {
        // @ hides socket warnings when the mail server drops us; send() still returns false
        $sent = @parent::_send_with_smtp();
        if (!$sent) {
            log_message('error', 'SMTP send failed, check the email settings');
        }

        if (is_resource($this->_smtp_connect) && (!$sent || !$this->smtp_keepalive)) {
            fclose($this->_smtp_connect);
        }

        return $sent;
    }
}
