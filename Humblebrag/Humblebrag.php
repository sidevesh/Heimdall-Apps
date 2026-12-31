<?php

namespace App\SupportedApps\Humblebrag;

class Humblebrag extends \App\SupportedApps implements \App\EnhancedApps
{
    public $config;
    private const MAX_STATS = 3;
    private const DEFAULT_STATS = ["drafts", "scheduled", "replies"];

    public function __construct()
    {
        $this->jar = new \GuzzleHttp\Cookie\CookieJar();
    }

    public function test()
    {
        try {
            $this->account();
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
                    "value" => number_format($value),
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
        $account = $this->account();
        $result = [];
        foreach ($selected as $key) {
            $field = $key === "views" ? "views_7d" : $key;
            if (!isset($account->$field) || !is_int($account->$field)) {
                throw new \RuntimeException(
                    "Failed: Invalid Humblebrag statistics"
                );
            }
            $result[$key] = $account->$field;
        }
        return $result;
    }

    private function account()
    {
        $this->login();
        $res = $this->request("api/v1/stats");
        if ($res->getStatusCode() === 401) {
            throw new \RuntimeException(
                "Failed: Invalid credentials, or the account is not approved yet"
            );
        }
        $result = json_decode((string) $res->getBody());
        if ($res->getStatusCode() !== 200 || !is_object($result)) {
            throw new \RuntimeException(
                "Failed: Could not read statistics; Humblebrag 0.12.2 or newer is required"
            );
        }
        return $result;
    }

    public function login()
    {
        if (empty($this->config->email) || empty($this->config->password)) {
            throw new \RuntimeException(
                "Failed: A Humblebrag email and password are required"
            );
        }
        $res = $this->request("api/v1/auth/login", "POST", [
            "email" => $this->config->email,
            "password" => $this->config->password,
        ]);
        if (in_array($res->getStatusCode(), [404, 405], true)) {
            throw new \RuntimeException(
                "Failed: Humblebrag 0.12.2 or newer is required"
            );
        }
        if ($res->getStatusCode() === 429) {
            throw new \RuntimeException(
                "Failed: Too many sign-in attempts, try again later"
            );
        }
        if ($res->getStatusCode() !== 200) {
            throw new \RuntimeException(
                "Failed: Invalid Humblebrag credentials"
            );
        }
    }

    private function request($endpoint, $method = "GET", $body = null)
    {
        $attrs = [
            "cookies" => $this->jar,
            "timeout" => 5,
            "connect_timeout" => 3,
            "allow_redirects" => false,
        ];
        if ($body !== null) {
            $attrs["json"] = $body;
        }
        try {
            $res = parent::execute(
                $this->url($endpoint),
                $attrs,
                null,
                $method
            );
        } catch (\Throwable $e) {
            $res = null;
        }
        if ($res === null) {
            throw new \RuntimeException(
                "Failed: Could not connect to Humblebrag"
            );
        }
        return $res;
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
