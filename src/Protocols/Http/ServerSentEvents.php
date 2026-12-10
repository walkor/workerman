<?php
/**
 * This file is part of workerman.
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the MIT-LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @author    walkor<walkor@workerman.net>
 * @copyright walkor<walkor@workerman.net>
 * @link      http://www.workerman.net/
 * @license   http://www.opensource.org/licenses/mit-license.php MIT License
 */

declare(strict_types=1);

namespace Workerman\Protocols\Http;

use Stringable;

use function preg_replace;
use function str_replace;

/**
 * Class ServerSentEvents
 * @package Workerman\Protocols\Http
 */
class ServerSentEvents implements Stringable
{
    /**
     * ServerSentEvents constructor.
     * $data for example ['event'=>'ping', 'data' => 'some thing', 'id' => 1000, 'retry' => 5000]
     */
    public function __construct(protected array $data) {}

    public function __toString(): string
    {
        $buffer = '';
        $data = $this->data;
        // CR, LF and CRLF all end a line in an event stream, so none of them may stay inside a field.
        foreach (['', 'event', 'id', 'retry'] as $field) {
            if (isset($data[$field])) {
                $data[$field] = str_replace(["\r", "\n"], '', (string)$data[$field]);
            }
        }
        if (isset($data[''])) {
            $buffer = ": {$data['']}\n";
        }
        if (isset($data['event'])) {
            $buffer .= "event: {$data['event']}\n";
        }
        if (isset($data['id'])) {
            $buffer .= "id: {$data['id']}\n";
        }
        if (isset($data['retry'])) {
            $buffer .= "retry: {$data['retry']}\n";
        }
        if (isset($data['data'])) {
            $buffer .= 'data: ' . preg_replace('/\r\n|\r|\n/', "\ndata: ", (string)$data['data']) . "\n";
        }
        return "$buffer\n";
    }
}
