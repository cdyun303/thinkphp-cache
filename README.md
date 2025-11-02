Thinkphp-Cache
=====
基于TP Cache 的封装，本缓存只支持redis和file驱动。

### 安装
```
composer require cdyun/thinkphp-cache
```

### 基于基础Cache封装的CacheEnforcer类
- 增加了全局默认参数配置（默认全局标签、默认过期时间）

- 保留默认缓存驱动接口，同时增加了单独的redis缓存接口
```PHP
use Cdyun\ThinkphpCache\CacheEnforcer;

file方法：set、get、delete、clear、has、handler
redis方法：setRedis、getRedis、delRedis、clearRedis、hasRedis、redisHandler
```