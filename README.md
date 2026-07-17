# NeoBank Web Penetration Testing Lab

금융 웹 서비스를 직접 구성하고, 게시판을 중심으로 웹 취약점을 재현·분석한 모의해킹 프로젝트입니다. 취약 환경과 부분 조치 환경을 함께 제공해 **취약점 발견 → 공격 재현 → 영향 분석 → 개선안 도출** 과정을 비교할 수 있도록 구성했습니다.

> [!CAUTION]
> 이 저장소에는 교육 목적으로 의도적으로 취약하게 작성된 코드가 포함되어 있습니다. 본인이 소유하거나 명시적으로 허가받은 격리 환경에서만 사용해야 하며, 인터넷에 공개된 서버로 배포하면 안 됩니다.

## 프로젝트 개요

| 구분 | 내용 |
|---|---|
| 점검 대상 | 직접 구축한 금융 웹 서비스 NeoBank |
| 점검 방식 | 소스 코드 검토 및 웹 애플리케이션 모의해킹 |
| 주요 도구 | Burp Suite, Docker, Browser DevTools |
| 기준 | 주요정보통신기반시설 기술적 취약점 분석·평가 방법 상세가이드(2026) 웹 서비스 항목 참고 |
| 결과물 | 취약 환경, 부분 조치 환경, 취약점 재현 및 개선안 |

## 담당 영역

- 게시판 기능을 중심으로 입력값과 요청·응답 흐름 분석
- Burp Suite를 활용한 패킷 가로채기 및 요청값 변조
- XSS, SQL Injection, CSRF 취약점 재현
- 취약점별 발생 조건, 영향 범위, 재현 절차와 증빙 정리
- 입력값 검증, 권한 확인, CSRF 방어 등 개선방안 제시

`remediated-app`의 코드는 프로젝트 산출물에 포함된 비교용 부분 조치 예시이며, 전체 서비스의 보안성을 보장하는 운영용 코드가 아닙니다.

## 저장소 구성

```text
penetration-testing-project/
├── vulnerable-app/        # 취약점 재현용 원본 환경
├── remediated-app/        # 일부 보안 조치를 반영한 비교 환경
├── SECURITY.md            # 안전한 실습 범위와 주의사항
└── README.md
```

두 환경을 브랜치가 아닌 디렉터리로 나란히 배치하여 코드와 동작 차이를 바로 비교할 수 있도록 정리했습니다.

## 시스템 구성

```mermaid
flowchart LR
    Client[Browser / Burp Suite] --> Nginx[nginx]
    Nginx --> PHP[PHP 8.1-FPM]
    PHP --> MySQL[(MySQL)]
    PHP --> Redis[(Redis Session)]
```

- nginx: 정적 파일 및 PHP 요청 라우팅
- PHP-FPM: 인증, 계좌, 송금, 게시판, 파일 처리 API
- MySQL: 사용자, 계좌, 거래, 게시글, FDS 데이터
- Redis: 로그인 세션과 로그인 실패 횟수 관리

## 점검 범위

| 분류 | 주요 점검 내용 | 확인 가능한 영향 |
|---|---|---|
| Injection | SQL Injection, Code Injection | 인증 우회, 데이터 조회, 서버 명령 실행 가능성 |
| Client-side | Stored XSS, CSRF | 세션 사용자 권한을 이용한 비정상 요청 가능성 |
| Access Control | 권한 검증 미흡, 관리자 페이지 노출 | 타 사용자 데이터 및 관리자 기능 접근 가능성 |
| File Handling | 파일 업로드, Path Traversal | 악성 파일 저장 및 내부 파일 노출 가능성 |
| Server-side | SSRF | 서버를 경유한 내부 자원 접근 가능성 |
| Authentication | 약한 비밀번호, 인증·복구 절차 미흡 | 계정 탈취 및 반복 로그인 시도 가능성 |
| Configuration | 디렉터리 인덱싱, 오류·정보 노출, 평문 전송 | 내부 구조와 민감정보 노출 가능성 |
| Business Logic | 송금 프로세스 검증 누락 | 비정상 금액 처리 가능성 |

## 주요 공격 흐름

### 게시판 기반 요청 변조

1. 게시글 작성·조회 요청을 Burp Suite로 확인
2. 입력값 검증과 출력 인코딩 여부 분석
3. 저장형 스크립트 실행 가능 여부 검증
4. 로그인 사용자의 권한으로 요청이 전송되는 흐름 확인
5. 발생 조건과 영향 범위를 정리하고 방어 방안 제시

### 인증 및 데이터 접근

1. 로그인 요청의 입력값 처리 방식 분석
2. 서버 쿼리 구성과 오류 응답 확인
3. 인증 우회 및 데이터 노출 가능성 검증
4. 매개변수화 쿼리와 일반화된 오류 응답 적용 전후 비교

## 조치 전후 비교

| 항목 | 취약 환경 | 부분 조치 환경 |
|---|---|---|
| 로그인 SQL 처리 | 입력값을 쿼리에 직접 결합 | Prepared Statement 사용 |
| 로그인 오류 | DB 오류 상세정보 노출 가능 | 일반화된 오류 메시지 반환 |
| 파일 업로드 | 블랙리스트와 파일명 치환 방식 | 확장자 화이트리스트와 서버 생성 파일명 사용 |
| 송금 출력값 | 입력값을 별도 처리 없이 사용 | `htmlspecialchars`를 적용해 출력값 인코딩 |
| 브라우저 정책 | 별도 CSP 없음 | 송금 API에 CSP 헤더 적용 |

부분 조치 환경에도 회원가입 쿼리, 송금 처리, CSRF 검증, SSRF, 비밀번호 저장 방식 등 추가 개선이 필요한 항목이 남아 있습니다. 이 저장소는 조치 완료 제품이 아니라 취약점 분석과 개선 방향을 설명하기 위한 실습 결과물입니다.

## 실행 방법

두 환경은 동일한 Docker 구성을 사용하며 기본 포트만 다릅니다. Docker Desktop 또는 Docker Engine과 Docker Compose가 필요합니다.

### 취약 환경

```bash
cd vulnerable-app
cp .env.example .env
docker compose up -d --build
```

접속: `http://localhost:8080`

### 부분 조치 환경

```bash
cd remediated-app
cp .env.example .env
docker compose up -d --build
```

접속: `http://localhost:8081`

실행 전 `.env`의 `MYSQL_ROOT_PASSWORD`를 로컬 실습용 값으로 변경하세요. 챗봇 기능을 사용하지 않으면 `GROQ_API_KEY`는 비워둘 수 있습니다.

### 종료 및 데이터 초기화

```bash
docker compose down
```

DB 볼륨까지 초기화해야 하는 경우 해당 실습 디렉터리에서 다음 명령을 사용합니다.

```bash
docker compose down -v
```

## 공개 저장소 정리 사항

- 외부 API 키를 소스 코드에서 제거하고 `.env`로 분리
- DB 설정값을 환경변수로 이동
- 실행 로그와 업로드 샘플 파일 제외
- MySQL과 Redis 포트를 호스트에 직접 공개하지 않도록 변경
- 웹 서비스 포트를 `127.0.0.1`에만 바인딩
- `.env`, 로그, 업로드 파일, 키 파일을 Git 추적 대상에서 제외

## 기술 스택

| 영역 | 기술 |
|---|---|
| Frontend | HTML, CSS, JavaScript |
| Backend | PHP 8.1-FPM |
| Database / Session | MySQL, Redis |
| Web Server | nginx |
| Environment | Docker, Docker Compose |
| Security Testing | Burp Suite, Browser DevTools |

## 한계 및 개선 방향

- 실습용 시드 데이터와 의도적으로 약한 인증 로직이 포함되어 있습니다.
- `remediated-app`은 부분 조치본이므로 운영 환경에 사용할 수 없습니다.
- 운영 수준으로 개선하려면 비밀번호 해싱, 서버 측 CSRF Token, 세션 쿠키 보안 속성, 객체 단위 권한 검증, 업로드 파일의 MIME·시그니처 검사와 실행 경로 분리가 필요합니다.
- MySQL 5.7과 PHP 8.1 기반 기존 실습 환경은 지원 주기를 고려해 업그레이드가 필요합니다.
- 자동화된 보안 회귀 테스트를 추가하면 취약점 조치 후 재발 여부를 지속적으로 확인할 수 있습니다.
