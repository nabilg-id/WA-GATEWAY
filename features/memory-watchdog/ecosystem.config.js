module.exports = {
  apps: [
    {
      name: 'wagateway',
      script: 'index.js',
      instances: 1,
      autorestart: true,
      watch: false,
      max_memory_restart: '750M',
      time: true,
      env: {
        NODE_ENV: 'production',
      },
    },
  ],
};

