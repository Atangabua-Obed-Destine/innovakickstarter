using UnityEngine;

// A checking tool for VECTORS_WORKSHEET.md.
// Do your sums on paper FIRST. Then type the worksheet's numbers into the Inspector,
// press Play and compare with the Console. If you disagree, find out who is wrong.
public class VectorCheck : MonoBehaviour
{
    [SerializeField] Vector3 from = new Vector3(0f, 0f, 0f);
    [SerializeField] Vector3 to = new Vector3(3f, 0f, 4f);
    [SerializeField] float speed = 2f;               // metres per second
    [SerializeField] float framesPerSecond = 60f;

    void Start()
    {
        Vector3 arrow = to - from;
        Debug.Log($"Arrow from 'from' to 'to': {arrow}");
        Debug.Log($"Its length (magnitude): {arrow.magnitude:F2} m");
        Debug.Log($"Its direction (normalized): {arrow.normalized}, length {arrow.normalized.magnitude:F2}");
        Debug.Log($"Vector3.Distance(from, to): {Vector3.Distance(from, to):F2} m");
        Debug.Log($"Seconds to get there at {speed} m/s: {arrow.magnitude / speed:F2} s");
        Debug.Log($"Metres moved in ONE frame at {framesPerSecond} fps: {speed / framesPerSecond:F3} m");
    }
}
