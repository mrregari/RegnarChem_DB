import hashlib
import hmac
import re
from flask import Blueprint, current_app, jsonify, request
from sqlalchemy.exc import IntegrityError
from ... import db
from ...models import Rating

feedback_bp = Blueprint("feedback", __name__, url_prefix="/api/ratings")
TOKEN_PATTERN = re.compile(r"^[a-f0-9]{32}$")

@feedback_bp.post("/")
def rate():
    token = request.headers.get("X-Device-Token", "")
    if not TOKEN_PATTERN.fullmatch(token):
        return jsonify(error="Не удалось определить устройство. Обновите страницу."), 400
    secret = current_app.config["DEVICE_TOKEN_SECRET"].encode()
    device_hash = hmac.new(secret, token.encode("ascii"), hashlib.sha256).hexdigest()
    data = request.get_json(silent=True) or {}
    kind, target = data.get("target_type"), str(data.get("target_id", ""))[:120]
    value = data.get("value")
    if kind not in {"reagent", "reaction", "calculator"} or not target:
        return jsonify(error="Некорректный объект оценки."), 400
    if not isinstance(value, int) or isinstance(value, bool) or value not in {-1, 1, 2, 3, 4, 5}:
        return jsonify(error="Недопустимая оценка."), 400
    row = Rating.query.filter_by(target_type=kind, target_id=target, device_hash=device_hash).first()
    if row:
        row.value = value
        db.session.commit()
        return jsonify(status="updated")
    db.session.add(Rating(target_type=kind, target_id=target, device_hash=device_hash, value=value))
    try:
        db.session.commit()
    except IntegrityError:
        db.session.rollback()
        return jsonify(error="Оценка уже отправлена с этого устройства."), 409
    return jsonify(status="created"), 201
