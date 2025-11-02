<?php
/**
 * CacheEnforcer.php
 * @author cdyun(121625706@qq.com)
 * @date 2025/11/3 1:30
 */

declare(strict_types=1);

namespace Cdyun\ThinkphpCache;

use think\facade\Cache;
use think\cache\Driver;
use think\facade\Log;
use Throwable;

class CacheEnforcer
{

    /**
     * file缓存驱动实例
     * @var Driver|null
     * @author cdyun(121625706@qq.com)
     */
    protected static ?Driver $instance = null;
    /**
     * redis缓存驱动
     * @var Driver|null
     * @author cdyun(121625706@qq.com)
     */
    protected static ?Driver $redisInstance = null;

    /**
     * 获取标签名称数组
     * @param string|array|null $tagName 可选的标签名称，可以是字符串或数组默认为null
     * @return array 包含唯一标签名称的数组，至少包含一个默认标签
     * @author cdyun(121625706@qq.com)
     */
    public static function getTag(string|array|null $tagName = null): array
    {
        $tags = $tagName ? (is_array($tagName) ? $tagName : [$tagName]) : [];
        $tags[] = self::getConfig('tag', 'sys');
        return array_unique($tags);
    }

    /**
     * 获取配置config
     * @param string|null $name - 名称
     * @param $default - 默认值
     * @return mixed
     * @author cdyun(121625706@qq.com)
     */
    public static function getConfig(?string $name = null, $default = null): mixed
    {
        if (!is_null($name)) {
            return config('cdyun.cache.' . $name, $default);
        }
        return config('cdyun.cache');
    }

    /**
     * 获取过期时间
     * @param int|null $expire
     * @return int
     * @author cdyun(121625706@qq.com)
     */
    public static function getExpire(?int $expire = null): int
    {
        // 区分 expire 是否为 null，避免将 0 误判为“假值”
        if ($expire === null) {
            $expire = self::getConfig('expire', 14400);
        }
        return $expire;
    }

    /**
     * 获取缓存实例
     * @return Driver|null
     * @author cdyun(121625706@qq.com)
     */
    public static function handler(): ?Driver
    {
        if (self::$instance === null) {
            $default = config('cache.default', 'file');
            self::$instance = Cache::store($default);
        }
        return self::$instance;
    }

    /**
     * 获取 Redis 缓存驱动
     * @return Driver|null
     * @author cdyun(121625706@qq.com)
     */
    public static function redisHandler(): ?Driver
    {
        if (self::$redisInstance === null) {
            self::$redisInstance = Cache::store('redis');
        }
        return self::$redisInstance;
    }

    /**
     * 根据键名判断缓存是否存在
     * @param string $key
     * @return bool
     * @author cdyun(121625706@qq.com)
     */
    public static function has(string $key): bool
    {
        try {
            return self::handler()->has($key);
        } catch (Throwable $e) {
            // 可选：记录日志或上报监控
            Log::error(json_encode([
                'message' => "Cache has failed for key: $key",
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ], JSON_UNESCAPED_UNICODE));
            return false;
        }
    }

    /**
     * 判断 Redis 缓存是否存在
     * @param string $key
     * @return bool
     * @author cdyun(121625706@qq.com)
     */
    public static function hasRedis(string $key): bool
    {
        try {
            return self::redisHandler()->has($key);
        } catch (Throwable $e) {
            // 可选：记录日志或上报监控
            Log::error(json_encode([
                "Redis has failed for key: $key",
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ], JSON_UNESCAPED_UNICODE));
            return false;
        }
    }

    /**
     * 获取缓存值
     * @param string $key
     * @param mixed|null $default
     * @param int|null $expire
     * @param string|array|null $tagName
     * @return mixed
     * @author cdyun(121625706@qq.com)
     */
    public static function get(string $key, mixed $default = null, ?int $expire = null, string|array|null $tagName = null): mixed
    {
        try {
            $cache = self::handler();
            if ($cache->has($key)) {
                $hit = $cache->get($key);
                if ($hit !== null) {
                    return $hit;
                }
            }
            $defaultValue = is_callable($default) ? $default() : $default;
            if ($defaultValue !== [] && $defaultValue !== null) {
                self::set($key, $defaultValue, self::getExpire($expire), self::getTag($tagName));
            }
            return $defaultValue;
        } catch (Throwable $e) {
            Log::error(json_encode([
                'message' => "Cache get failed for key: $key",
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ], JSON_UNESCAPED_UNICODE));
            return is_callable($default) ? $default() : $default;
        }
    }

    /**
     * 获取 Redis 缓存值，并支持自定义过期时间和标签名
     * @param string $key
     * @param mixed|null $default
     * @param int|null $expire
     * @param string|array|null $tagName
     * @return mixed
     * @author cdyun(121625706@qq.com)
     */
    public static function getRedis(string $key, mixed $default = null, ?int $expire = null, string|array|null $tagName = null): mixed
    {
        try {
            $cache = self::redisHandler();
            if ($cache->has($key)) {
                $hit = $cache->get($key);
                if ($hit !== null) {
                    return $hit;
                }
            }
            $defaultValue = is_callable($default) ? $default() : $default;
            if ($defaultValue !== [] && $defaultValue !== null) {
                self::setRedis($key, $defaultValue, self::getExpire($expire), self::getTag($tagName));
            }
            return $defaultValue;
        } catch (Throwable $e) {
            Log::error(json_encode([
                'message' => "Redis get failed for key: $key",
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ], JSON_UNESCAPED_UNICODE));
            return is_callable($default) ? $default() : $default;
        }
    }

    /**
     * 设置缓存项
     * @param string $key 缓存项的键
     * @param mixed $value 缓存项的值
     * @param int|null $expire 缓存项的过期时间（秒），null表示使用默认过期时间
     * @param string|array|null $tagName 缓存项的标签，可以是单个标签字符串或多个标签数组，null表示不使用标签
     * @return bool 成功设置缓存项则返回true，否则返回false
     * @author cdyun(121625706@qq.com)
     */
    public static function set(string $key, mixed $value, ?int $expire = null, string|array|null $tagName = null): bool
    {
        try {
            return self::handler()->tag(self::getTag($tagName))->set($key, $value, self::getExpire($expire));
        } catch (Throwable $e) {
            // 记录设置缓存项时发生的异常信息
            Log::error(json_encode([
                'message' => "Cache set failed for key: $key, tags: " . json_encode($tagName),
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ], JSON_UNESCAPED_UNICODE));
            return false;
        }
    }

    /**
     * 设置 Redis 缓存值，并支持自定义过期时间和标签名     *
     * @param string $key 缓存键名
     * @param mixed $value 缓存值（会自动序列化）
     * @param int|null $expire 过期时间（单位：秒），null 使用默认值，0 表示永不过期
     * @param string|array|null $tagName 标签名，所有缓存都含有默认标签
     * @return bool 成功返回 true，失败返回 false
     * @author cdyun(121625706@qq.com)
     */
    public static function setRedis(string $key, mixed $value, ?int $expire = null, string|array|null $tagName = null): bool
    {
        try {
            return self::redisHandler()->tag(self::getTag($tagName))->set($key, $value, self::getExpire($expire));
        } catch (Throwable $e) {
            Log::error(json_encode([
                'message' => "Redis set failed for key: $key, tags: " . json_encode($tagName),
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ], JSON_UNESCAPED_UNICODE));
            return false;
        }
    }

    /**
     * 根据键名删除缓存值
     * @param string $key
     * @return bool
     * @author cdyun(121625706@qq.com)
     */
    public static function delete(string $key): bool
    {
        try {
            return self::handler()->delete($key);
        } catch (Throwable $e) {
            // 可选：记录日志或上报监控
            Log::error(json_encode([
                'message' => "Cache delete failed for key: $key",
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ], JSON_UNESCAPED_UNICODE));
            return false;
        }
    }

    /**
     * 删除 Redis 缓存值
     * @param string $key
     * @return bool
     * @author cdyun(121625706@qq.com)
     */
    public static function delRedis(string $key): bool
    {
        try {
            return self::redisHandler()->delete($key);
        } catch (Throwable $e) {
            Log::error(json_encode([
                'message' => "Redis delete failed for key: $key",
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ], JSON_UNESCAPED_UNICODE));
            return false;
        }
    }

    /**
     * 清空缓存，支持按标签清除
     * @param string|array|null $tagName ,为空时使用默认标签
     * @return bool
     * @author cdyun(121625706@qq.com)
     */
    public static function clear(string|array|null $tagName = null): bool
    {
        try {
            $tag = $tagName ?: self::getTag();
            return self::handler()->tag($tag)->clear();
        } catch (Throwable $e) {
            // 可选：记录日志或上报监控
            Log::error(json_encode([
                'message' => 'Cache clear failed: ' . $e->getMessage(),
                'exception' => $e->getMessage(),
                'tag' => $tagName,
                'trace' => $e->getTraceAsString()
            ], JSON_UNESCAPED_UNICODE));
            return false;
        }
    }

    /**
     * 清空 Redis 缓存，支持按标签清除
     * @param string|array|null $tagName ,为空时使用默认标签
     * @return bool
     * @author cdyun(121625706@qq.com)
     */
    public static function clearRedis(string|array|null $tagName = null): bool
    {
        try {
            $tag = $tagName ?: self::getTag();
            return self::redisHandler()->tag($tag)->clear();
        } catch (Throwable $e) {
            Log::error(json_encode([
                'message' => 'Redis clear failed: ' . $e->getMessage(),
                'exception' => $e->getMessage(),
                'tag' => $tagName,
                'trace' => $e->getTraceAsString()
            ], JSON_UNESCAPED_UNICODE));
            return false;
        }
    }
}