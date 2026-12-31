<?php

namespace App\SupportedApps\Humblebrag;

class Humblebrag extends \App\SupportedApps implements \App\EnhancedApps
{
    public $config;
    private const MAX_STATS = 3;
    private const DEFAULT_STATS = ["drafts", "scheduled", "replies"];
    private const DRAFT_LIMIT = 50;
    private const REPLY_LIMIT = 30;

    public function __construct()
    {
    }

    public function test()
    {
        try {
            $this->draftCount("proposed");
            echo "Successfully communicated with the API";
        } catch (\Throwable $e) {
            echo $e->getMessage();
        }
    }

    public function livestats()
    {
        $data = ["visiblestats" => []];
        try {
            foreach ($this->statistics() as $key => $value) {
                $data["visiblestats"][] = (object) [
                    "title" => self::getAvailableStats()[$key],
                    "value" => $value,
                ];
            }
            return parent::getLiveStats("active", $data);
        } catch (\Throwable $e) {
            return parent::getLiveStats("inactive", $data);
        }
    }

    private function statistics()
    {
        $selected = $this->config->availablestats ?? [];
        if (!is_array($selected) || !$selected) {
            $selected = self::DEFAULT_STATS;
        }
        $selected = array_slice(
            array_values(
                array_intersect(
                    $selected,
                    array_keys(self::getAvailableStats())
                )
            ),
            0,
            self::MAX_STATS
        );
        if (!$selected) {
            throw new \RuntimeException(
                "Failed: Select at least one statistic"
            );
        }

        $account = null;
        $result = [];
        foreach ($selected as $key) {
            if ($key === "drafts") {
                $result[$key] = $this->draftCount("proposed");
            } elseif ($key === "scheduled") {
                $result[$key] = $this->draftCount("scheduled");
            } elseif ($key === "replies") {
                $result[$key] = $this->replyCount();
            } else {
                $account ??= $this->tool("get_stats", ["days" => 7]);
                $field = $key === "views" ? "impressions" : $key;
                if (!is_object($account) || !is_int($account->$field ?? null)) {
                    throw new \RuntimeException(
                        "Failed: Invalid Humblebrag statistics"
                    );
                }
                $result[$key] = number_format($account->$field);
            }
        }
        return $result;
    }

    private function draftCount($status)
    {
        $drafts = $this->tool("list_drafts", [
            "status" => $status,
            "limit" => self::DRAFT_LIMIT,
        ]);
        if (!is_array($drafts)) {
            throw new \RuntimeException("Failed: Invalid Humblebrag response");
        }
        return $this->capped(count($drafts), self::DRAFT_LIMIT);
    }

    private function replyCount()
    {
        $replies = $this->tool("list_replies", ["limit" => self::REPLY_LIMIT]);
        // With nothing to reply to, the tool answers with a sentence.
        if (is_string($replies)) {
            return "0";
        }
        if (!is_array($replies)) {
            throw new \RuntimeException("Failed: Invalid Humblebrag response");
        }
        return $this->capped(count($replies), self::REPLY_LIMIT);
    }

    private function capped($count, $limit)
    {
        return $count >= $limit ? $limit . "+" : (string) $count;
    }

    /**
     * Call one of Humblebrag's read-only MCP tools. The server is stateless,
     * so no initialize handshake is needed.
     */
    private function tool($name, array $arguments)
    {
        if (empty($this->config->apikey)) {
            throw new \RuntimeException(
                "Failed: A Humblebrag API token is required"
            );
        }
        $attrs = [
            "headers" => [
                "Accept" => "application/json",
                "Authorization" => "Bearer " . $this->config->apikey,
            ],
            "json" => [
                "jsonrpc" => "2.0",
                "id" => 1,
                "method" => "tools/call",
                "params" => [
                    "name" => $name,
                    "arguments" => (object) $arguments,
                ],
            ],
            "timeout" => 5,
            "connect_timeout" => 3,
            "allow_redirects" => false,
        ];
        try {
            $res = parent::execute($this->url("mcp"), $attrs, null, "POST");
        } catch (\Throwable $e) {
            throw new \RuntimeException(
                "Failed: Could not connect to Humblebrag"
            );
        }
        if ($res !== null && $res->getStatusCode() === 401) {
            throw new \RuntimeException(
                "Failed: Humblebrag rejected the API token"
            );
        }
        if ($res === null || $res->getStatusCode() !== 200) {
            throw new \RuntimeException(
                "Failed: Could not communicate with Humblebrag"
            );
        }
        $body = json_decode((string) $res->getBody());
        $text = $body->result->content[0]->text ?? null;
        if (!is_string($text) || ($body->result->isError ?? false)) {
            throw new \RuntimeException("Failed: Invalid Humblebrag response");
        }
        // Tools return JSON as text, or a plain sentence.
        return json_decode($text) ?? $text;
    }

    public function url($endpoint)
    {
        return parent::normaliseurl($this->config->url) . $endpoint;
    }

    public static function getAvailableStats()
    {
        return [
            "drafts" => "Drafts",
            "scheduled" => "Queued",
            "replies" => "Replies",
            "followers" => "Followers",
            "views" => "Views 7d",
        ];
    }
}
