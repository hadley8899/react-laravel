# Local ports

Every project has its own ports, so several can run on one machine. They only matter on a development machine: live does
not use them. When you start a project, take the next free set and add it here.

| Project | App | API | MySQL | Emails | Others |
|---|---|---|---|---|---|
| Shoutwren (`campaign-craft`) | 5173 | 8080 | 3307 | 8025 | mail 1025, Memcached 11211 |
| Get It Done | 5174 | 8004 | 3312 | 8026 | |
| Engine Bench | 5175 | 8002 | | 8027 | browser tests 5190 and 8003, preview 5191 |
| GarageArc (`garage-manager`) | 5176 | 8001 | 3309 | 8028 | website 8081, mail 1028 |
| Code Tycoon (`programming-game`) | 5177 | 8005 | 3310 | 8029 | mail 1029 |
| FleetGame | 5178 | 8006 | 3313 | 8030 | mail 1030 |
| Image Trainer | 5179 | 8007 | 3308 | 8031 | mail 1031 |
| Camera Detection | 5180 | 8010 | 3311 | 8032 | mail 1032 |
| Fleet Manager | 5181 | 18100 | 13308 | 18025 | mail 11025 |
| Pulseguard | 5182 | 8084 | 3314 | 8033 | mail 1033, Memcached 11212 |
| Farming game | 5183 | 8090 | 3317 | 8035 | sprite tool 5199 |
| Check Inn (`hotel-game`) | 5184 | 8091 | 3318 | 8036 | |
| Pegs & Puddles | 5185 | 8092 | 3319 | 8037 | website 5187 |
| Quarter Mile | 5186 | 8093 | 3320 | 8038 | live races 8094 |
| **This starter** | 5188 | 8088 | 3315 | 8034 | |
| video-gps | 5189 | | | | |
| Powder coat CRM | 4200 | 8009 | 3322 | | |
| DVSA importer | | | 13306 | | Memcached 11222 |
| **Next new project** | 5192 | 8095 | 3321 | 8040 | |

The app's port is fixed (`strictPort`), as the API only accepts requests from `FRONTEND_URL`. A dev server that finds its
port taken stops with an error rather than quietly moving to another one.
