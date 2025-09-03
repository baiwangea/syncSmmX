# SyncSMM - 高性能订单同步系统

一个基于ReactPHP的高性能SMM平台订单同步系统，实现供应商与SMM-X平台之间的自动化订单、价格和状态同步。

## 功能特性

- ✅ **每分钟同步供应商订单列表数据**
- ✅ **自动将新订单提交到SMM-X平台**
- ✅ **商品映射管理** (上游服务ID ↔️ SMM-X商品ID)
- ✅ **每日凌晨12点余额检查并记录日志**
- ✅ **定时同步SMM-X价格到供应商平台**
- ✅ **定时同步订单状态到供应商平台**
- ⚡ **高性能ReactPHP架构**
- 📊 **SQLite数据库存储**
- 📝 **详细日志记录**
- 🔧 **易于维护的模块化设计**

## 系统要求

- PHP 8.1+
- Composer
- SQLite3
- pcntl扩展 (用于信号处理)

## 安装部署

### 1. 克隆项目并安装依赖

```bash
# 下载项目文件
cd /path/to/your/project

# 安装Composer依赖
composer install --no-dev --optimize-autoloader
```

### 2. 配置环境变量

```bash
# 复制环境配置文件
cp .env.example .env

# 编辑配置文件
vim .env
```

### 3. 配置说明

编辑 `.env` 文件，配置以下关键参数：

```env
# 应用配置
APP_NAME=SyncSMM
APP_ENV=production
APP_DEBUG=false

# 数据库配置
DB_DRIVER=sqlite
DB_PATH=./storage/database/app.db

# 源平台API配置 (请根据实际API文档配置)
SOURCE_API_URL=https://your-source-platform.com/api
SOURCE_API_KEY=your_source_api_key
SOURCE_API_SECRET=your_source_api_secret
SOURCE_API_TIMEOUT=30

# SMM-X平台API配置
SMM_API_URL=https://smm-x.com/api
SMM_API_KEY=f311620fc24d9b3ab97d82bc898bc32a
SMM_API_TIMEOUT=30

# 同步设置
ORDER_SYNC_INTERVAL=60       # 订单同步间隔(秒)
PRICE_SYNC_INTERVAL=3600     # 价格同步间隔(秒)  
STATUS_SYNC_INTERVAL=300     # 状态同步间隔(秒)
BALANCE_CHECK_TIME=00:00     # 余额检查时间 HH:MM

# 日志配置
LOG_LEVEL=info
LOG_PATH=./storage/logs
LOG_MAX_FILES=14
```

### 4. 初始化数据库和目录

```bash
# 创建必要目录
mkdir -p storage/{database,logs}

# 设置权限
chmod -R 755 storage/
```

## 运行系统

### 启动应用

```bash
# 启动主程序
php app.php
```

### 手动执行任务

```bash
# 同步订单
php app.php task order_sync

# 处理新订单
php app.php task order_processing

# 同步价格
php app.php task price_sync

# 同步订单状态
php app.php task status_sync

# 检查余额
php app.php task balance_check

# 同步服务映射
php app.php task service_mapping
```

## 监控和管理

### HTTP API接口

应用启动后会在 `127.0.0.1:8080` 提供HTTP API：

- `GET /health` - 健康检查
- `GET /status` - 获取任务状态
- `GET /stats` - 获取统计数据

示例：
```bash
curl http://127.0.0.1:8080/health
curl http://127.0.0.1:8080/status
curl http://127.0.0.1:8080/stats
```

### 日志查看

```bash
# 查看应用日志
tail -f storage/logs/app.log

# 查看错误日志
tail -f storage/logs/error.log
```

### 数据库查询

```bash
# 连接SQLite数据库
sqlite3 storage/database/app.db

# 查看订单
SELECT * FROM orders ORDER BY created_at DESC LIMIT 10;

# 查看商品映射
SELECT * FROM product_mappings WHERE is_active = 1;

# 查看余额日志
SELECT * FROM balance_logs ORDER BY check_date DESC;

# 查看同步日志
SELECT * FROM sync_logs ORDER BY created_at DESC LIMIT 20;
```

## 系统守护进程

### 使用Systemd (推荐)

创建系统服务文件：

```bash
sudo vim /etc/systemd/system/syncsmm.service
```

```ini
[Unit]
Description=SyncSMM Order Synchronization Service
After=network.target

[Service]
Type=simple
User=www-data
Group=www-data
WorkingDirectory=/path/to/your/project
ExecStart=/usr/bin/php app.php
Restart=always
RestartSec=10
StandardOutput=journal
StandardError=journal

[Install]
WantedBy=multi-user.target
```

启动和管理服务：

```bash
# 重载systemd配置
sudo systemctl daemon-reload

# 启动服务
sudo systemctl start syncsmm

# 设置开机自启
sudo systemctl enable syncsmm

# 查看服务状态
sudo systemctl status syncsmm

# 查看日志
sudo journalctl -u syncsmm -f
```

### 使用Supervisor

安装Supervisor：
```bash
sudo apt-get install supervisor
```

创建配置文件：
```bash
sudo vim /etc/supervisor/conf.d/syncsmm.conf
```

```ini
[program:syncsmm]
command=/usr/bin/php app.php
directory=/path/to/your/project
autostart=true
autorestart=true
stderr_logfile=/var/log/syncsmm-error.log
stdout_logfile=/var/log/syncsmm-out.log
user=www-data
```

管理进程：
```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl start syncsmm
sudo supervisorctl status syncsmm
```

## 性能优化

### 1. PHP配置优化

在 `php.ini` 中设置：
```ini
memory_limit = 512M
max_execution_time = 0
opcache.enable=1
opcache.memory_consumption=128
opcache.max_accelerated_files=4000
opcache.revalidate_freq=60
```

### 2. 系统配置

```bash
# 增加文件描述符限制
echo 'fs.file-max = 65536' >> /etc/sysctl.conf

# 优化网络参数
echo 'net.core.rmem_max = 16777216' >> /etc/sysctl.conf
echo 'net.core.wmem_max = 16777216' >> /etc/sysctl.conf

# 应用配置
sysctl -p
```

### 3. 数据库优化

定期执行数据库维护：
```bash
# 数据库优化脚本
sqlite3 storage/database/app.db "VACUUM;"
sqlite3 storage/database/app.db "ANALYZE;"
```

## 故障排除

### 常见问题

1. **内存不足**
   - 增加PHP内存限制
   - 检查是否有内存泄漏

2. **API连接超时**
   - 检查网络连接
   - 增加超时时间设置
   - 查看API密钥是否正确

3. **数据库锁定**
   - 检查是否多个进程同时访问
   - 重启应用

4. **日志文件过大**
   - 配置日志轮转
   - 定期清理旧日志

### 调试模式

启用调试模式：
```env
APP_DEBUG=true
LOG_LEVEL=debug
```

查看详细日志：
```bash
tail -f storage/logs/app.log | grep DEBUG
```

## 开发和自定义

### 目录结构

```
├── src/
│   ├── Api/                 # API客户端
│   ├── Config/              # 配置管理
│   ├── Database/            # 数据库管理
│   ├── Http/                # HTTP服务和控制器
│   │   ├── Controller/      # HTTP控制器
│   ├── Models/              # 数据模型
│   ├── Services/            # 业务服务
│   └── Scheduler/           # 任务调度
├── storage/
│   ├── database/            # 数据库文件
│   └── logs/                # 日志文件
├── tests/                   # 单元测试
├── app.php                  # 主应用文件
├── composer.json            # 依赖配置
└── .env                     # 环境配置
```

### 添加自定义逻辑

1. **添加新的同步服务**：
   - 在 `src/Services/` 下创建新服务类
   - 在 `ApplicationKernel` 类中注册和调度

2. **修改API客户端**：
   - 编辑 `src/Api/` 下的相应文件
   - 添加新的API端点方法

3. **扩展数据模型**：
   - 修改 `src/Models/` 下的模型文件
   - 更新数据库表结构

4. **添加新的HTTP路由**：
   - 在 `src/Http/Controller/` 下创建新的控制器类
   - 在控制器中实现路由处理方法
   - 在 `src/Http/Routes.php` 中注册新路由，例如：
   ```php
   // 在 Routes::register() 方法中添加
   $myController = new MyController();
   $httpKernel->addRoute('/my-route', [$myController, 'handleRequest']);
   ```
   
5. **添加新的命令行任务**：
   - 在 `ApplicationKernel` 类中的 `runTask` 方法中添加新的任务处理分支
   - 确保在 `setupTasks` 方法中设置定时任务（如果需要）

## 联系支持

如有问题或需要技术支持，请：
1. 查看日志文件定位问题
2. 检查配置是否正确
3. 确认API密钥和网络连接
4. 提供详细的错误信息和日志

---

**注意**：首次运行前请确保正确配置所有API密钥和URL，测试API连接正常后再启动生产环境。