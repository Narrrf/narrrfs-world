<?php
declare(strict_types=1);
require_once __DIR__ . '/../../../config/admin-authorization.php';
narrrfs_require_admin_request('owner_control.reward_chamber.csrf.v1');
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store, max-age=0');
try { $in=json_decode((string)file_get_contents('php://input'),true,4,JSON_THROW_ON_ERROR); $scope=['box_save'=>'owner_control.reward_chamber.box_save.v1','pool_save'=>'owner_control.reward_chamber.pool_save.v1','claim_review'=>'owner_control.reward_chamber.claim_review.v1'][$in['action']??'']??null; if(!$scope)throw new InvalidArgumentException(); echo json_encode(['success'=>true,'csrf_token'=>narrrfs_issue_admin_csrf_token($_SESSION,null,null,$scope),'expires_in'=>NARRRFS_ADMIN_CSRF_TTL_SECONDS],JSON_THROW_ON_ERROR); }
catch(Throwable){http_response_code(400);echo json_encode(['success'=>false,'error'=>'invalid_action']);}
